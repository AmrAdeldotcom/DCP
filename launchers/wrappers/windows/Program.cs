using System.Diagnostics;
using System.Net;
using System.Net.Sockets;
using System.Reflection;
using Microsoft.Web.WebView2.Core;
using Microsoft.Web.WebView2.WinForms;

namespace DCP;

internal static class Program
{
    [STAThread]
    private static void Main()
    {
        ApplicationConfiguration.Initialize();
        var identity = Convert.ToHexString(System.Security.Cryptography.SHA256.HashData(
            System.Text.Encoding.UTF8.GetBytes(Path.GetFullPath(AppContext.BaseDirectory).ToUpperInvariant())));
        using var instance = new Mutex(true, @"Local\DCP.Desktop." + identity, out var createdNew);
        if (!createdNew)
        {
            MessageBox.Show("This DCP installation is already running. Use the existing DCP window instead of starting a second copy.",
                "DCP", MessageBoxButtons.OK, MessageBoxIcon.Information);
            return;
        }
        Application.Run(new MainWindow());
    }
}

internal sealed class MainWindow : Form
{
    private int Port { get; set; }
    private const string Repository = "AmrAdeldotcom/DCP";
    private readonly WebView2 view = new() { Dock = DockStyle.Fill };
    private readonly string root = AppContext.BaseDirectory.TrimEnd(Path.DirectorySeparatorChar);
    private Process? php;
    private string? resolvedUserDataRoot;
    private string? desktopControlToken;
    private readonly HttpClient updaterClient = new() { Timeout = TimeSpan.FromMinutes(20) };
    private CancellationTokenSource? updaterCancellation;
    private string LogPath => Path.Combine(resolvedUserDataRoot ?? Path.Combine(root, "DCP-UserData", "Windows"), "storage", "logs", "desktop-wrapper.log");

    public MainWindow()
    {
        Text = "DCP — Desktop Connector Platform";
        Width = 1280;
        Height = 840;
        MinimumSize = new Size(980, 680);
        try { Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath); } catch { }
        Controls.Add(view);
        Load += StartDcp;
        FormClosing += StopDcp;
    }

    private async void StartDcp(object? sender, EventArgs e)
    {
        string userData;
        try
        {
            userData = ResolveUserDataDirectory();
            Directory.CreateDirectory(Path.GetDirectoryName(LogPath)!);
            File.WriteAllText(LogPath, string.Empty); // One fresh desktop-wrapper log per app launch.
        }
        catch (Exception ex)
        {
            ShowStartupError("DCP cannot prepare its private user-data directory. Details: " + ex.Message);
            return;
        }
        var platform = Path.Combine(root, "platform");
        var publicDir = Path.Combine(platform, "public");
        var router = Path.Combine(publicDir, "router.php");
        var phpPath = FindCompatiblePhp(platform);
        if (!Directory.Exists(publicDir) || !File.Exists(router))
        {
            ShowStartupError("The DCP platform files are missing. Reinstall DCP from the official GitHub release.");
            return;
        }
        if (phpPath is null)
        {
            ShowStartupError("No compatible PHP runtime was found. Run platform\\scripts\\install-runtime-windows.ps1; DCP will not overwrite an existing PHP installation.");
            return;
        }
        Port = FindAvailablePort();
        if (Port == 0 && TryStopStaleOwnedPhp(userData, phpPath)) Port = FindAvailablePort();
        if (Port == 0)
        {
            ShowStartupError("DCP local port 60776 is still owned by another active process. DCP only stops PHP processes recorded as its own; close the other application using this port and restart DCP.");
            return;
        }
        AppendLog($"DCP startup: launching an isolated local PHP service on 127.0.0.1:{Port}{(Port == 60776 ? " (default port)" : " (OS-assigned fallback port; default port was unavailable)")}. Remote update check is deferred to background.");

        Directory.CreateDirectory(Path.Combine(userData, "data"));
        Directory.CreateDirectory(Path.Combine(userData, "storage"));
        var modelRoot = Path.Combine(root, "Models", "Windows");
        foreach (var modelFolder in new[] { "gguf", "raw", "converted", "quantized", "adapters", "datasets", "checkpoints", "exports", Path.Combine("cache", "huggingface"), Path.Combine("cache", "imatrix"), "staging" })
            Directory.CreateDirectory(Path.Combine(modelRoot, modelFolder));
        try
        {
            File.WriteAllText(Path.Combine(userData, "storage", "runtime-port.txt"), Port.ToString());
        }
        catch (Exception ex) { AppendLog("Could not persist local runtime port: " + ex.Message); }
        var start = new ProcessStartInfo
        {
            FileName = phpPath,
            WorkingDirectory = platform,
            UseShellExecute = false,
            CreateNoWindow = true,
            RedirectStandardOutput = true,
            RedirectStandardError = true
        };
        start.ArgumentList.Add("-d"); start.ArgumentList.Add("upload_max_filesize=20G");
        start.ArgumentList.Add("-d"); start.ArgumentList.Add("post_max_size=21G");
        start.ArgumentList.Add("-d"); start.ArgumentList.Add("max_input_time=0");
        start.ArgumentList.Add("-d"); start.ArgumentList.Add("max_execution_time=0");
        start.ArgumentList.Add("-S");
        start.ArgumentList.Add($"127.0.0.1:{Port}");
        start.ArgumentList.Add("-t");
        start.ArgumentList.Add(publicDir);
        start.ArgumentList.Add(router);
        start.Environment["DCP_PORT"] = Port.ToString();
        start.Environment["DCP_MODE"] = "desktop";
        start.Environment["DCP_USER_DATA_DIR"] = userData;
        start.Environment["DCP_MODELS_DIR"] = modelRoot;
        start.Environment["DCP_ENV_DIR"] = Path.Combine(root, "dcp-env");
        desktopControlToken = Convert.ToHexString(System.Security.Cryptography.RandomNumberGenerator.GetBytes(32));
        start.Environment["DCP_DESKTOP_CONTROL_TOKEN"] = desktopControlToken;

        try
        {
            php = Process.Start(start);
            if (php is null)
            {
                ShowStartupError("Windows could not start DCP's private PHP service. Check the desktop-wrapper log.");
                return;
            }
            php.OutputDataReceived += (_, args) => { if (args.Data is not null) AppendLog("[PHP] " + args.Data); };
            php.ErrorDataReceived += (_, args) => { if (args.Data is not null) AppendLog("[PHP error] " + args.Data); };
            php.BeginOutputReadLine();
            php.BeginErrorReadLine();
            var runtimePid = Path.Combine(userData, "storage", "runtime-pid.txt");
            File.WriteAllText(runtimePid, $"{php.Id}|{php.StartTime.ToUniversalTime().Ticks}|{Path.GetFullPath(phpPath)}");
            AppendLog("Started private PHP service, PID " + php.Id + "; recorded ownership marker.");
        }
        catch (Exception ex)
        {
            AppendLog("PHP startup failed: " + ex);
            ShowStartupError("DCP could not start its private PHP service. Details are in platform/UserData/Windows/storage/logs/desktop-wrapper.log.");
            return;
        }

        for (var attempt = 0; attempt < 30; attempt++)
        {
            if (await IsServerReadyAsync())
            {
                try
                {
                    var webViewData = Path.Combine(resolvedUserDataRoot ?? ResolveUserDataDirectory(), "WebView2");
                    Directory.CreateDirectory(webViewData);
                    var environment = await CoreWebView2Environment.CreateAsync(null, webViewData);
                    await view.EnsureCoreWebView2Async(environment);
                    view.CoreWebView2.Settings.AreDefaultContextMenusEnabled = true;
                    view.CoreWebView2.NavigationStarting += (_, args) =>
                    {
                        if (!IsInternal(args.Uri))
                        {
                            args.Cancel = true;
                            OpenExternal(args.Uri);
                        }
                    };
                    view.CoreWebView2.NewWindowRequested += (_, args) =>
                    {
                        args.Handled = true;
                        if (!IsInternal(args.Uri))
                            OpenExternal(args.Uri);
                    };
                    view.CoreWebView2.Navigate($"http://127.0.0.1:{Port}/");
                    AppendLog("DCP desktop UI loaded.");
                    updaterCancellation = new CancellationTokenSource();
                    _ = MonitorUpdatesInBackgroundAsync(updaterCancellation.Token);
                    return;
                }
                catch (Exception ex)
                {
                    AppendLog("WebView2 initialization failed: " + ex);
                    ShowStartupError("DCP could not initialize Microsoft Edge WebView2. Install or repair the WebView2 Runtime, then restart DCP.");
                    return;
                }
            }

            if (php is { HasExited: true })
            {
                AppendLog("PHP exited unexpectedly with code " + php.ExitCode);
                break;
            }
            await Task.Delay(200);
        }

        ShowStartupError("DCP PHP service did not become ready. Check platform\\UserData\\Windows\\storage\\logs\\desktop-wrapper.log.");
    }

    private async Task MonitorUpdatesInBackgroundAsync(CancellationToken cancellationToken)
    {
        using var timer = new PeriodicTimer(TimeSpan.FromMinutes(5));
        try
        {
            do
            {
                await CheckAndApplyUpdateInBackgroundAsync(cancellationToken);
                if (cancellationToken.IsCancellationRequested) break;
            } while (await timer.WaitForNextTickAsync(cancellationToken));
        }
        catch (OperationCanceledException) when (cancellationToken.IsCancellationRequested)
        {
            AppendLog("Background update monitoring stopped.");
        }
    }

    private async Task CheckAndApplyUpdateInBackgroundAsync(CancellationToken cancellationToken)
    {
        string? workRoot = null;
        string? runnerPath = null;
        var updaterLaunched = false;
        try
        {
            var metadata = Assembly.GetExecutingAssembly().GetCustomAttributes<AssemblyMetadataAttribute>();
            var currentVersion = metadata.FirstOrDefault(x => string.Equals(x.Key, "DCPVersion", StringComparison.OrdinalIgnoreCase))?.Value ?? "0.0.0";
            var currentRevision = int.TryParse(metadata.FirstOrDefault(x => string.Equals(x.Key, "DCPPackageRevision", StringComparison.OrdinalIgnoreCase))?.Value, out var revision)
                ? revision : 0;

            var preparation = await WindowsUpdateClient.PrepareAsync(
                root, currentVersion, currentRevision, updaterClient, cancellationToken);
            if (preparation is null)
            {
                AppendLog($"Signed release check: installed {currentVersion} revision {currentRevision}; no newer complete synchronized release is available.");
                return;
            }

            workRoot = preparation.WorkRoot;
            AppendLog($"Verified synchronized signed release {preparation.ReleaseTag}; selected {preparation.Strategy} package with {preparation.FileCount} files.");
            var answer = MessageBox.Show(
                this,
                $"DCP {preparation.Version} is available ({preparation.Strategy} update). Install it now and restart DCP?",
                "DCP update available",
                MessageBoxButtons.YesNo,
                MessageBoxIcon.Question);
            if (answer != DialogResult.Yes)
            {
                AppendLog("User deferred the signed DCP update; the verified package remains staged at " + workRoot);
                workRoot = null;
                updaterCancellation?.Cancel();
                return;
            }

            var runnerSource = Path.Combine(root, "platform", "scripts", "update-windows.ps1");
            if (!File.Exists(runnerSource))
                throw new InvalidOperationException("The local transactional Windows updater is missing.");
            runnerPath = Path.Combine(Path.GetTempPath(), "DCP-Update-" + Guid.NewGuid().ToString("N") + ".ps1");
            File.Copy(runnerSource, runnerPath, true);

            var launch = new ProcessStartInfo
            {
                FileName = "powershell.exe",
                UseShellExecute = false,
                CreateNoWindow = true
            };
            foreach (var argument in new[]
            {
                "-NoProfile", "-ExecutionPolicy", "Bypass", "-File", runnerPath,
                "-ProcessId", Environment.ProcessId.ToString(),
                "-SourceRoot", workRoot,
                "-InstallRoot", root,
                "-WorkRoot", workRoot
            })
                launch.ArgumentList.Add(argument);

            using var updaterProcess = Process.Start(launch)
                ?? throw new InvalidOperationException("Windows could not start the transactional DCP updater.");
            updaterLaunched = true;
            workRoot = null;
            runnerPath = null;
            AppendLog($"Launched signed {preparation.Strategy} update {preparation.ReleaseTag}; closing the old process for transactional apply.");
            BeginInvoke(() =>
            {
                MessageBox.Show(
                    this,
                    $"DCP will restart to install {preparation.ReleaseTag}. Your database, encryption key and user files are protected.",
                    "DCP update",
                    MessageBoxButtons.OK,
                    MessageBoxIcon.Information);
                Close();
            });
        }
        catch (OperationCanceledException) { }
        catch (Exception ex)
        {
            AppendLog("Signed background update check/apply preparation failed; continuing with installed version. " + ex);
            if (!updaterLaunched && workRoot is not null)
            {
                try { if (Directory.Exists(workRoot)) Directory.Delete(workRoot, true); } catch { }
            }
            if (!updaterLaunched && runnerPath is not null)
            {
                try { if (File.Exists(runnerPath)) File.Delete(runnerPath); } catch { }
            }
        }
    }

    private static int FindAvailablePort()
    {
        const int dcpPort = 60776;
        try
        {
            using var client = new TcpClient(AddressFamily.InterNetwork);
            var connect = client.BeginConnect(IPAddress.Loopback, dcpPort, null, null);
            try
            {
                if (!connect.AsyncWaitHandle.WaitOne(350))
                    return AllocateLoopbackPort();
                try
                {
                    client.EndConnect(connect);
                    // A successful connection means another listener owns the
                    // preferred port. Keep DCP usable on an isolated port.
                    return AllocateLoopbackPort();
                }
                catch (SocketException ex)
                {
                    return ex.SocketErrorCode == SocketError.ConnectionRefused
                        ? dcpPort
                        : AllocateLoopbackPort();
                }
            }
            finally { connect.AsyncWaitHandle.Close(); }
        }
        catch (SocketException ex)
        {
            return ex.SocketErrorCode == SocketError.ConnectionRefused
                ? dcpPort
                : AllocateLoopbackPort();
        }
        catch { return AllocateLoopbackPort(); }
    }

    private static int AllocateLoopbackPort()
    {
        using var listener = new TcpListener(IPAddress.Loopback, 0);
        listener.Start();
        var port = ((IPEndPoint)listener.LocalEndpoint).Port;
        listener.Stop();
        return port;
    }

    private bool TryStopStaleOwnedPhp(string userData, string phpPath)
    {
        var pidFile = Path.Combine(userData, "storage", "runtime-pid.txt");
        try
        {
            if (!File.Exists(pidFile)) return false;
            var parts = File.ReadAllText(pidFile).Split('|', 3);
            if (parts.Length != 3 || !int.TryParse(parts[0], out var pid) || pid <= 0 ||
                !long.TryParse(parts[1], out var startTicks)) return false;
            using var process = Process.GetProcessById(pid);
            if (process.HasExited) { File.Delete(pidFile); return true; }
            var image = process.MainModule?.FileName;
            if (string.IsNullOrWhiteSpace(image) ||
                !Path.GetFullPath(image).Equals(Path.GetFullPath(phpPath), StringComparison.OrdinalIgnoreCase) ||
                process.StartTime.ToUniversalTime().Ticks != startTicks ||
                !Path.GetFullPath(parts[2]).Equals(Path.GetFullPath(phpPath), StringComparison.OrdinalIgnoreCase))
            {
                AppendLog("A stale runtime PID marker did not match the recorded PHP executable/start time; no process was stopped.");
                return false;
            }
            AppendLog($"Stopping orphaned DCP-owned PHP process {pid} after verifying executable and start time.");
            process.Kill(true);
            if (!process.WaitForExit(8000)) return false;
            File.Delete(pidFile);
            return true;
        }
        catch (ArgumentException) { try { File.Delete(pidFile); } catch { } return true; }
        catch (Exception ex) { AppendLog("Could not safely recover stale DCP PHP process: " + ex.Message); return false; }
    }

    private static bool HasExistingUserData(string path)
    {
        return File.Exists(Path.Combine(path, "data", "dcp.sqlite"))
            || File.Exists(Path.Combine(path, "storage", "keys", "master.key"));
    }

    private string ResolveUserDataDirectory()
    {
        var localAppData = Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData);
        var portable = Path.Combine(root, "platform", "UserData", "Windows");
        var rootLegacy = Path.Combine(root, "DCP-UserData", "Windows");
        var installLegacy = Path.Combine(Path.GetPathRoot(root) ?? "C:\\", "DCP", "DCP-UserData", "Windows");
        var legacy = Path.Combine(localAppData, "DCP", "DCP-UserData", "Windows");
        var fallback = Path.Combine(localAppData, "DiGiPL", "DCP", "DCP-UserData", "Windows");

        // Older Windows packages stored the real database, encryption key and
        // model cache under LocalAppData\DCP. Reuse that directory in place
        // when the new portable location has no data. Never silently create a
        // fresh device identity beside an existing profile or move model files.
        if (!HasExistingUserData(portable) && HasExistingUserData(rootLegacy))
        {
            Directory.CreateDirectory(Path.Combine(rootLegacy, "storage", "logs"));
            resolvedUserDataRoot = rootLegacy;
            AppendLog("Reusing existing root-level DCP user data in place; no database, key or model files were moved.");
            return rootLegacy;
        }
        if (!HasExistingUserData(portable) && HasExistingUserData(installLegacy))
        {
            Directory.CreateDirectory(Path.Combine(installLegacy, "storage", "logs"));
            resolvedUserDataRoot = installLegacy;
            AppendLog("Reusing existing C:\\DCP Windows user data in place; no database, key or model files were moved.");
            return installLegacy;
        }
        if (!HasExistingUserData(portable) && HasExistingUserData(legacy))
        {
            Directory.CreateDirectory(Path.Combine(legacy, "storage", "logs"));
            resolvedUserDataRoot = legacy;
            AppendLog("Reusing existing legacy Windows DCP user data in place; no database, key or model files were moved.");
            return legacy;
        }
        if (!HasExistingUserData(portable) && HasExistingUserData(fallback))
        {
            Directory.CreateDirectory(Path.Combine(fallback, "storage", "logs"));
            resolvedUserDataRoot = fallback;
            AppendLog("Reusing existing DiGiPL DCP user data in place.");
            return fallback;
        }

        try
        {
            Directory.CreateDirectory(Path.Combine(portable, "storage", "logs"));
            var probe = Path.Combine(portable, "storage", ".dcp-write-probe-" + Guid.NewGuid().ToString("N"));
            File.WriteAllText(probe, "ok");
            File.Delete(probe);
            resolvedUserDataRoot = portable;
            return portable;
        }
        catch (UnauthorizedAccessException)
        {
            Directory.CreateDirectory(fallback);
            if (Directory.Exists(portable)) CopyMissingUserData(portable, fallback);
            resolvedUserDataRoot = fallback;
            return fallback;
        }
    }

    private static void CopyMissingUserData(string source, string destination)
    {
        Directory.CreateDirectory(destination);
        foreach (var directory in Directory.GetDirectories(source, "*", SearchOption.AllDirectories))
        {
            var relative = Path.GetRelativePath(source, directory);
            Directory.CreateDirectory(Path.Combine(destination, relative));
        }
        foreach (var file in Directory.GetFiles(source, "*", SearchOption.AllDirectories))
        {
            var relative = Path.GetRelativePath(source, file);
            var target = Path.Combine(destination, relative);
            Directory.CreateDirectory(Path.GetDirectoryName(target)!);
            if (!File.Exists(target)) File.Copy(file, target, false);
        }
    }

    private string? FindCompatiblePhp(string platform)
    {
        var candidates = new List<string>();
        var path = Environment.GetEnvironmentVariable("PATH") ?? string.Empty;
        foreach (var directory in path.Split(Path.PathSeparator, StringSplitOptions.RemoveEmptyEntries))
        {
            var candidate = Path.Combine(directory.Trim(), "php.exe");
            if (File.Exists(candidate)) candidates.Add(candidate);
        }
        candidates.Add(Path.Combine(root, "dcp-env", "runtime", "php", "windows-x64", "php.exe"));
        candidates.Add(Path.Combine(root, "runtime", "php", "php.exe")); // backward-compatible package path

        foreach (var candidate in candidates.Distinct(StringComparer.OrdinalIgnoreCase))
        {
            if (IsCompatiblePhp(candidate))
            {
                AppendLog("Selected compatible PHP runtime: " + candidate);
                return candidate;
            }
        }
        return null;
    }

    private static bool IsCompatiblePhp(string candidate)
    {
        if (!File.Exists(candidate)) return false;
        try
        {
            var start = new ProcessStartInfo
            {
                FileName = candidate,
                UseShellExecute = false,
                CreateNoWindow = true,
                RedirectStandardOutput = true,
                RedirectStandardError = true
            };
            start.ArgumentList.Add("-r");
            start.ArgumentList.Add("echo (version_compare(PHP_VERSION,'8.2.0','>=') && extension_loaded('pdo_sqlite') && extension_loaded('curl') && extension_loaded('intl') && extension_loaded('mbstring') && extension_loaded('fileinfo') && extension_loaded('openssl') && extension_loaded('sodium')) ? 'DCP_OK' : 'DCP_MISSING';");
            using var process = Process.Start(start);
            if (process is null) return false;
            var output = process.StandardOutput.ReadToEnd();
            _ = process.StandardError.ReadToEnd();
            if (!process.WaitForExit(5000))
            {
                process.Kill(true);
                return false;
            }
            return process.ExitCode == 0 && output.Trim() == "DCP_OK";
        }
        catch { return false; }
    }

    private async Task<bool> IsServerReadyAsync()
    {
        try
        {
            using var handler = new SocketsHttpHandler
            {
                UseProxy = false,
                ConnectTimeout = TimeSpan.FromMilliseconds(500)
            };
            using var client = new HttpClient(handler) { Timeout = TimeSpan.FromMilliseconds(900) };
            using var response = await client.GetAsync($"http://127.0.0.1:{Port}/api/bootstrap");
            return response.IsSuccessStatusCode;
        }
        catch { return false; }
    }

    private static bool IsInternal(string uri)
    {
        if (!Uri.TryCreate(uri, UriKind.Absolute, out var address)) return false;
        return (address.Scheme == Uri.UriSchemeHttp || address.Scheme == Uri.UriSchemeHttps) &&
            (address.Host.Equals("127.0.0.1", StringComparison.OrdinalIgnoreCase) ||
             address.Host.Equals("localhost", StringComparison.OrdinalIgnoreCase));
    }

    private static void OpenExternal(string uri)
    {
        try { Process.Start(new ProcessStartInfo(uri) { UseShellExecute = true }); }
        catch { }
    }

    private void AppendLog(string message)
    {
        try
        {
            Directory.CreateDirectory(Path.GetDirectoryName(LogPath)!);
            lock (this)
                File.AppendAllText(LogPath, $"[{DateTimeOffset.Now:O}] {message}{Environment.NewLine}");
        }
        catch { }
    }

    private void ShowStartupError(string message)
    {
        AppendLog(message);
        MessageBox.Show(message, "DCP", MessageBoxButtons.OK, MessageBoxIcon.Error);
    }

    private void StopDcp(object? sender, FormClosingEventArgs e)
    {
        updaterCancellation?.Cancel();
        try
        {
            if (php is { HasExited: false } && !string.IsNullOrWhiteSpace(desktopControlToken))
            {
                using var handler = new SocketsHttpHandler { UseProxy = false, ConnectTimeout = TimeSpan.FromSeconds(2) };
                using var client = new HttpClient(handler) { Timeout = TimeSpan.FromSeconds(5) };
                using var request = new HttpRequestMessage(HttpMethod.Post, $"http://127.0.0.1:{Port}/api/desktop/shutdown");
                request.Headers.Add("X-DCP-Desktop-Token", desktopControlToken);
                using var response = client.SendAsync(request).GetAwaiter().GetResult();
                AppendLog($"Managed local AI shutdown endpoint returned HTTP {(int)response.StatusCode}.");
            }
        }
        catch (Exception ex) { AppendLog("Managed local AI shutdown warning: " + ex.Message); }
        updaterClient.Dispose();
        try
        {
            if (php is { HasExited: false })
            {
                AppendLog("Stopping DCP private PHP service and its owned child processes.");
                php.Kill(true);
                if (!php.WaitForExit(8000))
                {
                    AppendLog("PHP process tree did not exit within 8 seconds; forcing termination of the owned process tree.");
                    php.Kill(true);
                    php.WaitForExit(3000);
                }
                AppendLog(php.HasExited ? "DCP PHP process tree exited; local port can be released." : "WARNING: DCP PHP process tree is still exiting; ownership marker retained for safe recovery.");
            }
        }
        catch (Exception ex) { AppendLog("PHP shutdown warning: " + ex.Message); }
        try
        {
            if (resolvedUserDataRoot is not null && php is { HasExited: true })
            {
                File.Delete(Path.Combine(resolvedUserDataRoot, "storage", "runtime-port.txt"));
                File.Delete(Path.Combine(resolvedUserDataRoot, "storage", "runtime-pid.txt"));
            }
        }
        catch (Exception ex) { AppendLog("Could not clear runtime ownership markers: " + ex.Message); }
    }
}
