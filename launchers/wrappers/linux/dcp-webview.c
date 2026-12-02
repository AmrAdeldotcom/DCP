#include <gtk/gtk.h>
#include <webkit2/webkit2.h>
#include <glib/gstdio.h>
#include <signal.h>
#include <unistd.h>
#include <sys/wait.h>
#include <sys/socket.h>
#include <netinet/in.h>
#include <arpa/inet.h>
#include <errno.h>
#include <fcntl.h>
#include <sys/file.h>
#include <limits.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

#define DCP_LOCAL_PORT 60776

static GPid php_pid = 0;
static int instance_lock_fd = -1;
static gchar *desktop_control_token = NULL;
static guint dcp_port = DCP_LOCAL_PORT;
static gchar *dcp_root = NULL;
static gchar *user_data_root = NULL;
static gchar *runtime_pid_file = NULL;
static gchar *runtime_port_file = NULL;

static gboolean dcp_port_available(void) {
    int fd = socket(AF_INET, SOCK_STREAM, 0);
    if (fd < 0) return FALSE;
    struct sockaddr_in address;
    memset(&address, 0, sizeof(address));
    address.sin_family = AF_INET;
    address.sin_addr.s_addr = htonl(INADDR_LOOPBACK);
    address.sin_port = htons(DCP_LOCAL_PORT);
    int result = connect(fd, (struct sockaddr *)&address, sizeof(address));
    int saved_errno = errno;
    close(fd);
    // TIME_WAIT/CLOSE_WAIT are not active listeners. A refused connection
    // means the fixed DCP port is available.
    return result < 0 && saved_errno == ECONNREFUSED;
}

static gboolean argv_contains(const gchar *buffer, gsize length, const gchar *needle) {
    if (!buffer || !needle || !*needle) return FALSE;
    for (gsize offset = 0; offset < length;) {
        const gchar *arg = buffer + offset;
        gsize remaining = length - offset;
        gsize arg_len = strnlen(arg, remaining);
        if (arg_len == strlen(needle) && memcmp(arg, needle, arg_len) == 0) return TRUE;
        if (arg_len >= remaining) break;
        offset += arg_len + 1;
    }
    return FALSE;
}

static gboolean stop_stale_owned_php(const gchar *php, const gchar *router, const gchar *listen) {
    if (!runtime_pid_file || !g_file_test(runtime_pid_file, G_FILE_TEST_IS_REGULAR)) return FALSE;
    gchar *record = NULL;
    gsize record_len = 0;
    if (!g_file_get_contents(runtime_pid_file, &record, &record_len, NULL)) return FALSE;

    gchar **parts = g_strsplit(record, "|", 5);
    g_free(record);
    if (!parts[0] || !parts[1] || !parts[2] || !parts[3]) {
        g_strfreev(parts);
        return FALSE;
    }

    gchar *end = NULL;
    long parsed_pid = strtol(parts[0], &end, 10);
    if (!end || *end != '\0' || parsed_pid <= 1 || parsed_pid > INT_MAX) {
        g_strfreev(parts);
        return FALSE;
    }

    pid_t pid = (pid_t)parsed_pid;
    gchar proc_exe_path[64];
    gchar proc_cmd_path[64];
    gchar proc_exe[PATH_MAX];
    g_snprintf(proc_exe_path, sizeof(proc_exe_path), "/proc/%ld/exe", parsed_pid);
    g_snprintf(proc_cmd_path, sizeof(proc_cmd_path), "/proc/%ld/cmdline", parsed_pid);
    ssize_t exe_len = readlink(proc_exe_path, proc_exe, sizeof(proc_exe) - 1);
    if (exe_len <= 0) {
        g_remove(runtime_pid_file);
        g_strfreev(parts);
        return TRUE;
    }
    proc_exe[exe_len] = '\0';

    gchar *expected_php = realpath(php, NULL);
    gchar *cmdline = NULL;
    gsize cmd_len = 0;
    gboolean read_cmd = g_file_get_contents(proc_cmd_path, &cmdline, &cmd_len, NULL);
    gboolean owned = expected_php && g_strcmp0(proc_exe, expected_php) == 0 &&
        g_strcmp0(parts[1], expected_php) == 0 &&
        g_strcmp0(parts[2], router) == 0 && g_strcmp0(parts[3], listen) == 0 &&
        read_cmd && argv_contains(cmdline, cmd_len, router) && argv_contains(cmdline, cmd_len, listen);

    free(expected_php);
    g_free(cmdline);
    g_strfreev(parts);

    if (!owned) {
        g_printerr("DCP: runtime PID marker did not match the PHP executable and command line; refusing to stop PID %ld.\n", parsed_pid);
        return FALSE;
    }

    g_printerr("DCP: stopping orphaned DCP-owned PHP process %ld after verifying its identity.\n", parsed_pid);
    kill(pid, SIGTERM);
    for (int i = 0; i < 60; i++) {
        if (kill(pid, 0) < 0 && errno == ESRCH) break;
        g_usleep(50000);
    }
    if (kill(pid, 0) == 0) {
        kill(pid, SIGKILL);
        for (int i = 0; i < 20; i++) {
            if (kill(pid, 0) < 0 && errno == ESRCH) break;
            g_usleep(50000);
        }
    }
    gboolean stopped = kill(pid, 0) < 0 && errno == ESRCH;
    if (stopped) g_remove(runtime_pid_file);
    return stopped;
}

static gboolean webkit_load_failed(WebKitWebView *view, WebKitLoadEvent event,
    const gchar *uri, GError *error, gpointer data) {
    g_printerr("DCP WebKit load failed (event=%d, uri=%s): %s\n",
        event, uri ? uri : "(null)", error ? error->message : "unknown error");
    return FALSE;
}

static gboolean ready(gpointer data) {
    WebKitWebView *view = WEBKIT_WEB_VIEW(data);
    GError *error = NULL;
    GSocketClient *client = g_socket_client_new();

    if (php_pid > 0) {
        int status = 0;
        pid_t exited = waitpid(php_pid, &status, WNOHANG);
        if (exited == php_pid) {
            g_spawn_close_pid(exited);
            php_pid = 0;
            GtkWidget *dialog = gtk_message_dialog_new(NULL, GTK_DIALOG_MODAL,
                GTK_MESSAGE_ERROR, GTK_BUTTONS_CLOSE,
                "DCP local PHP service exited during startup. Check platform/UserData/Linux/storage/logs/desktop-wrapper.log.");
            gtk_dialog_run(GTK_DIALOG(dialog));
            gtk_widget_destroy(dialog);
            gtk_main_quit();
            g_object_unref(client);
            return G_SOURCE_REMOVE;
        }
    }

    GSocketConnection *connection = g_socket_client_connect_to_host(
        client, "127.0.0.1", dcp_port, NULL, &error);
    if (connection) {
        g_object_unref(connection);
        g_object_unref(client);
        gchar *url = g_strdup_printf("http://127.0.0.1:%u/", dcp_port);
        webkit_web_view_load_uri(view, url);
        g_free(url);
        return G_SOURCE_REMOVE;
    }

    g_clear_error(&error);
    g_object_unref(client);
    return G_SOURCE_CONTINUE;
}

static gboolean is_internal_uri(const gchar *uri) {
    GUri *u = g_uri_parse(uri, G_URI_FLAGS_NONE, NULL);
    if (!u) return FALSE;
    const gchar *scheme = g_uri_get_scheme(u);
    const gchar *host = g_uri_get_host(u);
    gboolean ok = scheme && host &&
        (!g_ascii_strcasecmp(scheme, "http") || !g_ascii_strcasecmp(scheme, "https")) &&
        (!g_ascii_strcasecmp(host, "127.0.0.1") || !g_ascii_strcasecmp(host, "localhost"));
    g_uri_unref(u);
    return ok;
}

static gboolean navigation_policy(WebKitWebView *view, WebKitPolicyDecision *decision,
    WebKitPolicyDecisionType type, gpointer data) {
    if (type != WEBKIT_POLICY_DECISION_TYPE_NAVIGATION_ACTION &&
        type != WEBKIT_POLICY_DECISION_TYPE_NEW_WINDOW_ACTION) return FALSE;
    WebKitNavigationPolicyDecision *nav = WEBKIT_NAVIGATION_POLICY_DECISION(decision);
    WebKitURIRequest *req = webkit_navigation_policy_decision_get_request(nav);
    const gchar *uri = webkit_uri_request_get_uri(req);
    if (is_internal_uri(uri)) {
        webkit_policy_decision_use(decision);
        return TRUE;
    }
    webkit_policy_decision_ignore(decision);
    if (uri && *uri) g_app_info_launch_default_for_uri(uri, NULL, NULL);
    return TRUE;
}

static void stop_php_service(void) {
    if (php_pid <= 0) return;
    // Only terminate the exact child created by this DCP wrapper.
    kill(php_pid, SIGTERM);
    int status = 0;
    pid_t result = 0;
    for (int i = 0; i < 60; i++) {
        result = waitpid(php_pid, &status, WNOHANG);
        if (result == php_pid || (result < 0 && errno == ECHILD)) break;
        g_usleep(50000);
    }
    if (result == 0) {
        kill(php_pid, SIGKILL);
        while (waitpid(php_pid, &status, 0) < 0 && errno == EINTR) {}
    }
    g_spawn_close_pid(php_pid);
    php_pid = 0;
}

static void request_managed_shutdown(void) {
    if (!desktop_control_token || !*desktop_control_token) return;
    GError *error = NULL;
    GSocketClient *client = g_socket_client_new();
    g_socket_client_set_timeout(client, 4);
    GSocketConnection *connection = g_socket_client_connect_to_host(client, "127.0.0.1", dcp_port, NULL, &error);
    if (!connection) { g_clear_error(&error); g_object_unref(client); return; }
    gchar *request = g_strdup_printf(
        "POST /api/desktop/shutdown HTTP/1.1\r\nHost: 127.0.0.1:%u\r\nX-DCP-Desktop-Token: %s\r\nContent-Length: 0\r\nConnection: close\r\n\r\n",
        dcp_port, desktop_control_token);
    gsize written = 0;
    g_output_stream_write_all(g_io_stream_get_output_stream(G_IO_STREAM(connection)), request,
        strlen(request), &written, NULL, &error);
    if (error) { g_printerr("DCP managed local AI shutdown request failed: %s\n", error->message); g_clear_error(&error); }
    else g_output_stream_flush(g_io_stream_get_output_stream(G_IO_STREAM(connection)), NULL, NULL);
    g_free(request);
    g_io_stream_close(G_IO_STREAM(connection), NULL, NULL);
    g_object_unref(connection);
    g_object_unref(client);
}

static void shutdown_app(GtkWidget *widget, gpointer data) {
    request_managed_shutdown();
    stop_php_service();
    if (runtime_pid_file) g_remove(runtime_pid_file);
    if (runtime_port_file) g_remove(runtime_port_file);
    if (instance_lock_fd >= 0) { flock(instance_lock_fd, LOCK_UN); close(instance_lock_fd); instance_lock_fd = -1; }
    gtk_main_quit();
}

int main(int argc, char **argv) {
    gtk_init(&argc, &argv);

    const gchar *root = g_getenv("DCP_ROOT");
    gchar *exe_dir = NULL;
    if (!root) {
        gchar exe[PATH_MAX];
        ssize_t n = readlink("/proc/self/exe", exe, sizeof(exe) - 1);
        if (n > 0) {
            exe[n] = '\0';
            exe_dir = g_path_get_dirname(exe);
            root = exe_dir;
        } else {
            root = ".";
        }
    }
    dcp_root = g_canonicalize_filename(root, NULL);

    gchar *platform = g_build_filename(dcp_root, "platform", NULL);
    gchar *pub = g_build_filename(platform, "public", NULL);
    gchar *router = g_build_filename(pub, "router.php", NULL);
    gchar *php = g_build_filename(dcp_root, "dcp-env", "runtime", "php", "linux-x64", "bin", "php", NULL);
    if (!g_file_test(php, G_FILE_TEST_IS_EXECUTABLE)) {
        g_free(php);
        php = g_find_program_in_path("php");
    }
    if (!php) {
        g_printerr("DCP requires PHP CLI. Run Run-DCP.sh to install runtime dependencies.\n");
        return 1;
    }
    if (!g_file_test(pub, G_FILE_TEST_IS_DIR) || !g_file_test(router, G_FILE_TEST_IS_REGULAR)) {
        g_printerr("DCP platform package is incomplete: public/router.php is missing.\n");
        return 1;
    }

    user_data_root = g_build_filename(platform, "UserData", "Linux", NULL);
    gchar *storage = g_build_filename(user_data_root, "storage", NULL);
    gchar *logs = g_build_filename(storage, "logs", NULL);
    g_mkdir_with_parents(logs, 0700);
    gchar *log_path = g_build_filename(logs, "desktop-wrapper.log", NULL);
    int log_fd = open(log_path, O_WRONLY | O_CREAT | O_APPEND, 0600);
    if (log_fd >= 0) { dup2(log_fd, STDOUT_FILENO); dup2(log_fd, STDERR_FILENO); close(log_fd); }
    g_free(log_path); g_free(logs);
    g_mkdir_with_parents(storage, 0700);
    gchar *lock_path = g_build_filename(storage, "desktop-wrapper.lock", NULL);
    instance_lock_fd = open(lock_path, O_CREAT | O_RDWR, 0600);
    g_free(lock_path);
    if (instance_lock_fd < 0 || flock(instance_lock_fd, LOCK_EX | LOCK_NB) != 0) {
        GtkWidget *dialog = gtk_message_dialog_new(NULL, GTK_DIALOG_MODAL, GTK_MESSAGE_INFO, GTK_BUTTONS_CLOSE,
            "This DCP installation is already running. Use the existing DCP window instead of starting a second copy.");
        gtk_dialog_run(GTK_DIALOG(dialog)); gtk_widget_destroy(dialog);
        if (instance_lock_fd >= 0) { close(instance_lock_fd); instance_lock_fd = -1; }
        g_free(storage); g_free(platform); g_free(pub); g_free(router); g_free(php); g_free(exe_dir); g_free(dcp_root);
        return 0;
    }
    runtime_pid_file = g_build_filename(storage, "runtime-pid.txt", NULL);
    runtime_port_file = g_build_filename(storage, "runtime-port.txt", NULL);

    gchar *models = g_build_filename(dcp_root, "Models", "Linux", NULL);
    const gchar *model_dirs[] = {
        "gguf", "raw", "converted", "quantized", "adapters", "datasets",
        "checkpoints", "exports", "cache/huggingface", "cache/imatrix", "staging", NULL
    };
    g_mkdir_with_parents(models, 0700);
    for (int i = 0; model_dirs[i]; i++) {
        gchar *dir = g_build_filename(models, model_dirs[i], NULL);
        g_mkdir_with_parents(dir, 0700);
        g_free(dir);
    }
    // Keep the model-root string alive until it has been copied into the
    // child environment below. Freeing it here caused DCP_MODELS_DIR to point
    // at reused heap memory, sending Local AI downloads/imports into a random
    // path under Platform and making valid GGUF models impossible to launch.

    gchar *listen = g_strdup_printf("127.0.0.1:%u", dcp_port);
    if (!dcp_port_available() && !stop_stale_owned_php(php, router, listen)) {
        g_printerr("DCP local port %u is still owned by another active process.\n", dcp_port);
        return 1;
    }
    if (!dcp_port_available()) {
        g_printerr("DCP local port %u remains unavailable after owned-process recovery.\n", dcp_port);
        return 1;
    }

    gchar *args[] = {
        php, "-d", "upload_max_filesize=20G", "-d", "post_max_size=21G",
        "-d", "max_input_time=0", "-d", "max_execution_time=0",
        "-S", listen, "-t", pub, router, NULL
    };
    gchar **environment = g_get_environ();
    environment = g_environ_setenv(environment, "DCP_MODE", "desktop", TRUE);
    environment = g_environ_setenv(environment, "DCP_USER_DATA_DIR", user_data_root, TRUE);
    environment = g_environ_setenv(environment, "DCP_MODELS_DIR", models, TRUE);
    gchar *env_root = g_build_filename(dcp_root, "dcp-env", NULL);
    environment = g_environ_setenv(environment, "DCP_ENV_DIR", env_root, TRUE);
    desktop_control_token = g_uuid_string_random();
    environment = g_environ_setenv(environment, "DCP_DESKTOP_CONTROL_TOKEN", desktop_control_token, TRUE);
    GError *error = NULL;
    if (!g_spawn_async(platform, args, environment, G_SPAWN_DO_NOT_REAP_CHILD,
        NULL, NULL, &php_pid, &error)) {
        g_printerr("DCP PHP start failed: %s\n", error->message);
        g_clear_error(&error);
        g_strfreev(environment);
        return 1;
    }
    g_strfreev(environment);

    gchar *php_real = realpath(php, NULL);
    gchar *pid_record = g_strdup_printf("%ld|%s|%s|%s",
        (long)php_pid, php_real ? php_real : php, router, listen);
    g_file_set_contents(runtime_pid_file, pid_record, -1, NULL);
    g_chmod(runtime_pid_file, 0600);
    gchar *port_record = g_strdup_printf("%u\n", dcp_port);
    g_file_set_contents(runtime_port_file, port_record, -1, NULL);
    g_chmod(runtime_port_file, 0600);
    free(php_real);
    g_free(pid_record);
    g_free(port_record);

    GtkWidget *window = gtk_window_new(GTK_WINDOW_TOPLEVEL);
    gtk_window_set_title(GTK_WINDOW(window), "DCP — Desktop Connector Platform");
    gtk_window_set_default_size(GTK_WINDOW(window), 1280, 840);
    gtk_window_set_position(GTK_WINDOW(window), GTK_WIN_POS_CENTER);

    WebKitWebView *view = WEBKIT_WEB_VIEW(webkit_web_view_new());
    g_signal_connect(view, "decide-policy", G_CALLBACK(navigation_policy), NULL);
    g_signal_connect(view, "load-failed", G_CALLBACK(webkit_load_failed), NULL);
    gtk_container_add(GTK_CONTAINER(window), GTK_WIDGET(view));
    g_signal_connect(window, "destroy", G_CALLBACK(shutdown_app), NULL);
    g_timeout_add(300, ready, view);
    gtk_widget_show_all(window);
    gtk_main();

    g_free(storage);
    g_free(platform);
    g_free(pub);
    g_free(router);
    g_free(php);
    g_free(listen);
    g_free(exe_dir);
    g_free(dcp_root);
    g_free(user_data_root);
    g_free(runtime_pid_file);
    g_free(runtime_port_file);
    g_free(desktop_control_token);
    return 0;
}
