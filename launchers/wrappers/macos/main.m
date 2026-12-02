#import <Cocoa/Cocoa.h>
#import <WebKit/WebKit.h>
#import <UniformTypeIdentifiers/UniformTypeIdentifiers.h>
#import <unistd.h>
#import <fcntl.h>
#import <sys/file.h>
#import <errno.h>
#import <signal.h>
#import <sys/socket.h>
#import <netinet/in.h>
#import <arpa/inet.h>
#import <CommonCrypto/CommonDigest.h>
#import <string.h>

@interface DCPAppDelegate : NSObject <NSApplicationDelegate, WKNavigationDelegate, WKUIDelegate>
@property(nonatomic,strong) NSWindow *window;
@property(nonatomic,strong) WKWebView *webView;
@property(nonatomic,strong) NSTask *phpTask;
@property(nonatomic,strong) NSTask *phpAliasTask;
@property(nonatomic,assign) BOOL ownsAliasPHP;
@property(nonatomic,strong) NSTask *updateCheckTask;
@property(nonatomic,strong) NSTask *updateApplyTask;
@property(nonatomic,strong) NSTimer *updateCheckTimer;
@property(nonatomic,strong) NSString *lastOfferedUpdateKey;
@property(nonatomic,strong) NSString *phpBinaryPath;
@property(nonatomic,strong) NSDictionary<NSString *,NSString *> *phpEnvironment;
@property(nonatomic,assign) BOOL ownsPHP;
@property(nonatomic,assign) int instanceLockFD;
@property(nonatomic,strong) NSString *desktopControlToken;
@property(nonatomic,assign) NSInteger port;
@property(nonatomic,strong) NSURL *platformURL;
@property(nonatomic,strong) NSURL *userDataURL;
- (void)loadAttempt:(NSInteger)attempt;
- (void)startPHPIfNeeded;
- (void)checkForUpdates;
@end

@implementation DCPAppDelegate
- (instancetype)init {
    self=[super init];
    if(self) self.instanceLockFD=-1;
    return self;
}
- (void)applicationDidFinishLaunching:(NSNotification *)note {
    NSURL *root=[[[NSBundle mainBundle] bundleURL] URLByDeletingLastPathComponent];
    self.platformURL=[root URLByAppendingPathComponent:@"platform" isDirectory:YES];
    NSURL *newUserData=[self.platformURL URLByAppendingPathComponent:@"UserData/macOS" isDirectory:YES];
    NSURL *legacyUserData=[self.platformURL URLByAppendingPathComponent:@"UserData/legacy-root-DCP-UserData/macOS" isDirectory:YES];
    BOOL newHasIdentity=[[NSFileManager defaultManager] fileExistsAtPath:[[newUserData URLByAppendingPathComponent:@"data/dcp.sqlite"] path]] || [[NSFileManager defaultManager] fileExistsAtPath:[[newUserData URLByAppendingPathComponent:@"storage/keys/master.key"] path]];
    BOOL legacyHasIdentity=[[NSFileManager defaultManager] fileExistsAtPath:[[legacyUserData URLByAppendingPathComponent:@"data/dcp.sqlite"] path]] || [[NSFileManager defaultManager] fileExistsAtPath:[[legacyUserData URLByAppendingPathComponent:@"storage/keys/master.key"] path]];
    self.userDataURL=(newHasIdentity || !legacyHasIdentity) ? newUserData : legacyUserData;
    NSURL *lockStorage=[self.userDataURL URLByAppendingPathComponent:@"storage" isDirectory:YES];
    [[NSFileManager defaultManager] createDirectoryAtURL:lockStorage withIntermediateDirectories:YES attributes:@{NSFilePosixPermissions:@0700} error:nil];
    NSString *lockPath=[[lockStorage URLByAppendingPathComponent:@"desktop-wrapper.lock"] path];
    self.instanceLockFD=open(lockPath.fileSystemRepresentation,O_CREAT|O_RDWR,0600);
    if(self.instanceLockFD<0 || flock(self.instanceLockFD,LOCK_EX|LOCK_NB)!=0){
        if(self.instanceLockFD>=0){close(self.instanceLockFD);self.instanceLockFD=-1;}
        NSAlert *alert=[NSAlert new];alert.messageText=@"DCP is already running";alert.informativeText=@"Use the existing DCP window instead of starting a second copy.";[alert runModal];[NSApp terminate:nil];return;
    }
    WKWebViewConfiguration *config=[[WKWebViewConfiguration alloc] init];
    self.webView=[[WKWebView alloc] initWithFrame:NSMakeRect(0,0,1280,820) configuration:config];
    self.webView.navigationDelegate=self;
    self.webView.UIDelegate=self;
    self.window=[[NSWindow alloc] initWithContentRect:NSMakeRect(0,0,1280,820)
        styleMask:(NSWindowStyleMaskTitled|NSWindowStyleMaskClosable|NSWindowStyleMaskMiniaturizable|NSWindowStyleMaskResizable)
        backing:NSBackingStoreBuffered defer:NO];
    self.window.title=@"DCP — Desktop Connector Platform";
    self.window.minSize=NSMakeSize(980,680);
    [self.window center];
    self.window.contentView=self.webView;
    [self.window makeKeyAndOrderFront:nil];
    [self.window orderFrontRegardless];
    [NSApp activateIgnoringOtherApps:YES];
    [self startPHPIfNeeded];
    [self loadAttempt:0];
}
// DCP owns its local interface. Any non-local navigation is handed to the
// user's default browser so external sites cannot run inside the DCP WebView.
- (BOOL)isDCPInternalURL:(NSURL *)url {
    NSString *host=url.host.lowercaseString ?: @"";
    return ([url.scheme.lowercaseString isEqualToString:@"http"] || [url.scheme.lowercaseString isEqualToString:@"https"]) &&
           ([host isEqualToString:@"127.0.0.1"] || [host isEqualToString:@"localhost"]);
}
- (void)webView:(WKWebView *)webView runOpenPanelWithParameters:(WKOpenPanelParameters *)parameters initiatedByFrame:(WKFrameInfo *)frame completionHandler:(void (^)(NSArray<NSURL *> * _Nullable URLs))completionHandler {
    NSOpenPanel *panel=[NSOpenPanel openPanel];
    panel.canChooseFiles=YES; panel.canChooseDirectories=NO; panel.allowsMultipleSelection=parameters.allowsMultipleSelection;
    panel.allowedContentTypes=@[([UTType typeWithFilenameExtension:@"gguf"] ?: [UTType typeWithIdentifier:@"public.data"])];
    panel.message=@"Choose a GGUF model to copy into DCP private model storage";
    [panel beginWithCompletionHandler:^(NSModalResponse response){ completionHandler(response==NSModalResponseOK ? panel.URLs : nil); }];
}
- (BOOL)isSafeExternalURL:(NSURL *)url {
    NSString *scheme=url.scheme.lowercaseString ?: @"";
    return [scheme isEqualToString:@"https"] || [scheme isEqualToString:@"http"] || [scheme isEqualToString:@"mailto"];
}
- (void)webView:(WKWebView *)webView decidePolicyForNavigationAction:(WKNavigationAction *)action decisionHandler:(void (^)(WKNavigationActionPolicy))decisionHandler {
    NSURL *url=action.request.URL;
    if(url && [self isDCPInternalURL:url]) { decisionHandler(WKNavigationActionPolicyAllow); return; }
    // WKWebView represents an iframe's srcdoc document as about:srcdoc. It is
    // an internal child-frame document, not an external URL and must never be
    // handed to Finder/LaunchServices. Keep it inside WebKit.
    if(url && [url.scheme.lowercaseString isEqualToString:@"about"] && action.targetFrame && !action.targetFrame.isMainFrame && [url.absoluteString.lowercaseString hasPrefix:@"about:srcdoc"]) {
        decisionHandler(WKNavigationActionPolicyAllow); return;
    }
    decisionHandler(WKNavigationActionPolicyCancel);
    if(url && [self isSafeExternalURL:url]) {
        dispatch_async(dispatch_get_main_queue(), ^{ [[NSWorkspace sharedWorkspace] openURL:url]; });
    }
}
- (WKWebView *)webView:(WKWebView *)webView createWebViewWithConfiguration:(WKWebViewConfiguration *)configuration forNavigationAction:(WKNavigationAction *)action windowFeatures:(WKWindowFeatures *)windowFeatures {
    NSURL *url=action.request.URL;
    if(url && [self isDCPInternalURL:url]) { [webView loadRequest:action.request]; }
    else if(url && [self isSafeExternalURL:url]) { [[NSWorkspace sharedWorkspace] openURL:url]; }
    // Reject about:, data:, javascript:, file: and other non-web schemes.
    // In particular, never ask LaunchServices to open about:srcdoc.
    return nil;
}
- (NSInteger)availablePort {
    const NSInteger dcpPort=60776;
    int fd=socket(AF_INET,SOCK_STREAM,0);
    if(fd<0) return 0;
    struct sockaddr_in address; memset(&address,0,sizeof(address));
    address.sin_len=sizeof(address); address.sin_family=AF_INET;
    address.sin_addr.s_addr=htonl(INADDR_LOOPBACK); address.sin_port=htons((uint16_t)dcpPort);
    // Probe for an actual listener. Binding a temporary socket is too strict:
    // recently closed PHP connections can leave the port in TIME_WAIT even
    // though no process is listening, which prevented an immediate DCP restart.
    int result=connect(fd,(struct sockaddr *)&address,sizeof(address));
    int connectError=errno;
    close(fd);
    if(result==0) return 0;
    return connectError==ECONNREFUSED ? dcpPort : 0;
}
- (BOOL)isCompatiblePHP:(NSString *)path {
    NSTask *task=[[NSTask alloc] init];
    task.executableURL=[NSURL fileURLWithPath:path];
    task.arguments=@[@"-r", @"echo (version_compare(PHP_VERSION,'8.2.0','>=') && extension_loaded('pdo_sqlite') && extension_loaded('curl') && extension_loaded('intl') && extension_loaded('mbstring') && extension_loaded('fileinfo') && extension_loaded('openssl') && extension_loaded('sodium') && class_exists('PharData') && function_exists('posix_kill')) ? 'DCP_OK' : 'DCP_MISSING';"];
    NSPipe *pipe=[NSPipe pipe];task.standardOutput=pipe;task.standardError=[NSFileHandle fileHandleWithNullDevice];
    NSError *error=nil;
    if(![task launchAndReturnError:&error])return NO;
    NSData *data=[pipe.fileHandleForReading readDataToEndOfFile];
    [task waitUntilExit];
    NSString *output=[[NSString alloc] initWithData:data encoding:NSUTF8StringEncoding] ?: @"";
    return task.terminationStatus==0 && [output containsString:@"DCP_OK"];
}
- (BOOL)isVerifiedManagedPHP:(NSString *)path {
    NSURL *binaryURL=[NSURL fileURLWithPath:path];
    NSURL *parent=[binaryURL URLByDeletingLastPathComponent];
    NSURL *runtimeURL=[parent.lastPathComponent isEqualToString:@"bin"] ? [parent URLByDeletingLastPathComponent] : parent;
    NSString *runtimeRoot=runtimeURL.path;
    NSString *checksumPath=[runtimeRoot stringByAppendingPathComponent:@"php.sha256"];
    NSString *expected=[NSString stringWithContentsOfFile:checksumPath encoding:NSUTF8StringEncoding error:nil];
    expected=[[expected stringByTrimmingCharactersInSet:[NSCharacterSet whitespaceAndNewlineCharacterSet]] lowercaseString];
    if(expected.length!=CC_SHA256_DIGEST_LENGTH*2) return NO;
    NSData *binary=[NSData dataWithContentsOfFile:path options:NSDataReadingMappedIfSafe error:nil];
    if(!binary) return NO;
    unsigned char digest[CC_SHA256_DIGEST_LENGTH];
    CC_SHA256(binary.bytes,(CC_LONG)binary.length,digest);
    NSMutableString *actual=[NSMutableString stringWithCapacity:CC_SHA256_DIGEST_LENGTH*2];
    for(NSUInteger i=0;i<CC_SHA256_DIGEST_LENGTH;i++) [actual appendFormat:@"%02x",digest[i]];
    return [actual isEqualToString:expected];
}
- (BOOL)stopStaleOwnedPHP:(NSString *)php router:(NSString *)router listen:(NSString *)listen marker:(NSString *)marker {
    NSString *pidPath=[[self.userDataURL URLByAppendingPathComponent:@"storage" isDirectory:YES] URLByAppendingPathComponent:marker].path;
    NSString *record=[NSString stringWithContentsOfFile:pidPath encoding:NSUTF8StringEncoding error:nil];
    NSArray<NSString *> *parts=[record componentsSeparatedByString:@"|"];
    if(parts.count!=4) return NO;
    pid_t pid=(pid_t)[parts[0] intValue];
    if(pid<=1 || ![parts[1] isEqualToString:php] || ![parts[2] isEqualToString:router] || ![parts[3] isEqualToString:listen]) return NO;
    NSTask *probe=[NSTask new];
    probe.executableURL=[NSURL fileURLWithPath:@"/bin/ps"];
    probe.arguments=@[@"-p",[NSString stringWithFormat:@"%d",pid],@"-o",@"command="];
    NSPipe *pipe=[NSPipe pipe];probe.standardOutput=pipe;probe.standardError=[NSFileHandle fileHandleWithNullDevice];
    NSError *error=nil;if(![probe launchAndReturnError:&error]) return NO;
    NSData *data=[pipe.fileHandleForReading readDataToEndOfFile];[probe waitUntilExit];
    NSString *command=[[NSString alloc] initWithData:data encoding:NSUTF8StringEncoding] ?: @"";
    if(probe.terminationStatus!=0 || [command rangeOfString:php].location==NSNotFound || [command rangeOfString:router].location==NSNotFound || [command rangeOfString:listen].location==NSNotFound) return NO;
    kill(pid,SIGTERM);
    for(int i=0;i<60;i++){if(kill(pid,0)<0 && errno==ESRCH) break;usleep(50000);}
    if(kill(pid,0)==0){kill(pid,SIGKILL);for(int i=0;i<20;i++){if(kill(pid,0)<0 && errno==ESRCH) break;usleep(50000);}}
    BOOL stopped=kill(pid,0)<0 && errno==ESRCH;
    if(stopped){[[NSFileManager defaultManager] removeItemAtPath:pidPath error:nil];}
    return stopped;
}
- (void)startPHPIfNeeded {
#if defined(__arm64__)
    NSString *managedName=@"macos-arm64";
#else
    NSString *managedName=@"macos-x64";
#endif
    NSURL *appRoot=[self.platformURL URLByDeletingLastPathComponent];
    NSURL *managed=[appRoot URLByAppendingPathComponent:[NSString stringWithFormat:@"dcp-env/runtime/php/%@/bin/php",managedName]];
    NSURL *managedFlat=[appRoot URLByAppendingPathComponent:[NSString stringWithFormat:@"dcp-env/runtime/php/%@/php",managedName]];
    NSURL *legacy=[[[self.platformURL URLByDeletingLastPathComponent] URLByAppendingPathComponent:@"runtime/php/bin/php"] copy];
    NSArray *phpCandidates=@[managed.path,managedFlat.path,@"/opt/homebrew/bin/php",@"/usr/local/bin/php",legacy.path];
    NSString *php=nil;
    BOOL managedPHP=NO;
    for(NSString *candidate in phpCandidates){
        BOOL candidateIsManaged=[candidate isEqualToString:managed.path] || [candidate isEqualToString:managedFlat.path];
        if(candidateIsManaged && ![self isVerifiedManagedPHP:candidate]) continue;
        if([[NSFileManager defaultManager] isExecutableFileAtPath:candidate] && [self isCompatiblePHP:candidate]){
            php=candidate;
            managedPHP=candidateIsManaged;
            break;
        }
    }
    if(!php){[self.webView loadHTMLString:@"<h2>Compatible PHP 8.2+ is required</h2><p>Run dcp-env/scripts/bootstrap-macos.sh. DCP will not replace an existing PHP installation.</p>" baseURL:nil];return;}
    self.phpBinaryPath=php;
    NSURL *publicDir=[self.platformURL URLByAppendingPathComponent:@"public" isDirectory:YES];
    NSURL *router=[publicDir URLByAppendingPathComponent:@"router.php"];
    self.port=[self availablePort];
    NSString *listen=[NSString stringWithFormat:@"127.0.0.1:%ld",(long)60776];
    if(self.port<=0 && [self stopStaleOwnedPHP:php router:router.path listen:listen marker:@"runtime-pid.txt"]) self.port=[self availablePort];
    if(self.port<=0){[self.webView loadHTMLString:@"<h2>DCP local port 60776 is still owned by another active process</h2><p>DCP checked its own runtime PID marker but will not stop an unrelated process. Close the application using this port, then restart DCP.</p>" baseURL:nil];return;}
    NSURL *dataDir=[self.userDataURL URLByAppendingPathComponent:@"data" isDirectory:YES];
    NSURL *storageDir=[self.userDataURL URLByAppendingPathComponent:@"storage" isDirectory:YES];
    NSURL *modelsDir=[[appRoot URLByAppendingPathComponent:@"Models" isDirectory:YES] URLByAppendingPathComponent:@"macOS" isDirectory:YES];
    [[NSFileManager defaultManager] createDirectoryAtURL:dataDir withIntermediateDirectories:YES attributes:@{NSFilePosixPermissions:@0700} error:nil];
    [[NSFileManager defaultManager] createDirectoryAtURL:storageDir withIntermediateDirectories:YES attributes:@{NSFilePosixPermissions:@0700} error:nil];
    [[NSFileManager defaultManager] createDirectoryAtURL:modelsDir withIntermediateDirectories:YES attributes:@{NSFilePosixPermissions:@0700} error:nil];
    for(NSString *modelFolder in @[@"gguf",@"raw",@"converted",@"quantized",@"adapters",@"datasets",@"checkpoints",@"exports",@"cache/huggingface",@"cache/imatrix",@"staging"]) {
        NSURL *folder=[modelsDir URLByAppendingPathComponent:modelFolder isDirectory:YES];
        [[NSFileManager defaultManager] createDirectoryAtURL:folder withIntermediateDirectories:YES attributes:@{NSFilePosixPermissions:@0700} error:nil];
    }
    NSURL *logs=[storageDir URLByAppendingPathComponent:@"logs" isDirectory:YES];
    [[NSFileManager defaultManager] createDirectoryAtURL:logs withIntermediateDirectories:YES attributes:@{NSFilePosixPermissions:@0700} error:nil];
    NSURL *log=[logs URLByAppendingPathComponent:@"desktop-wrapper.log"];
    [[NSFileManager defaultManager] removeItemAtPath:log.path error:nil];
    [[NSFileManager defaultManager] createFileAtPath:log.path contents:nil attributes:@{NSFilePosixPermissions:@0600}];
    NSFileHandle *handle=[NSFileHandle fileHandleForWritingAtPath:log.path];
    self.phpTask=[[NSTask alloc] init];
    self.phpTask.executableURL=[NSURL fileURLWithPath:php];
    NSString *address=[NSString stringWithFormat:@"127.0.0.1:%ld",(long)self.port];
    self.phpTask.arguments=@[@"-d",@"upload_max_filesize=20G",@"-d",@"post_max_size=21G",@"-d",@"max_input_time=0",@"-d",@"max_execution_time=0",@"-S",address,@"-t",publicDir.path,router.path];
    self.phpTask.currentDirectoryURL=self.platformURL;
    NSMutableDictionary *environment=[NSMutableDictionary dictionaryWithDictionary:[[NSProcessInfo processInfo] environment]];
    // DCP embedded PHP/libcurl can stall on external HTTPS when launched with
    // the per-process macOS /var/folders TMPDIR. Keep temporary files in the
    // system /tmp directory for a predictable outbound network environment.
    environment[@"TMPDIR"]=@"/tmp";
    environment[@"DCP_MODE"]=@"desktop";
    environment[@"DCP_USER_DATA_DIR"]=self.userDataURL.path;
    environment[@"DCP_MODELS_DIR"]=[modelsDir path];
    environment[@"DCP_ENV_DIR"]=[[appRoot URLByAppendingPathComponent:@"dcp-env" isDirectory:YES] path];
    self.desktopControlToken=[[NSUUID UUID] UUIDString];
    environment[@"DCP_DESKTOP_CONTROL_TOKEN"]=self.desktopControlToken;
    if(managedPHP){
        NSURL *runtimeRoot=[[managed URLByDeletingLastPathComponent] URLByDeletingLastPathComponent];
        environment[@"PHPRC"]=[[runtimeRoot URLByAppendingPathComponent:@"php.ini"] path];
        environment[@"PHP_INI_SCAN_DIR"]=[[runtimeRoot URLByAppendingPathComponent:@"conf.d" isDirectory:YES] path];
    }
    self.phpTask.environment=environment;
    self.phpEnvironment=[environment copy];

    // Recover an interrupted package transaction before starting the PHP API.
    NSString *installRoot=self.platformURL.URLByDeletingLastPathComponent.path;
    NSString *updaterScript=[self.platformURL URLByAppendingPathComponent:@"scripts/update-macos.php"].path;
    NSTask *recovery=[NSTask new];
    recovery.executableURL=[NSURL fileURLWithPath:php];
    recovery.arguments=@[updaterScript,@"--recover",@"--root",installRoot,@"--pid",[NSString stringWithFormat:@"%d",getpid()]];
    recovery.environment=environment;
    NSPipe *recoveryErrors=[NSPipe pipe];
    recovery.standardOutput=[NSFileHandle fileHandleWithNullDevice];
    recovery.standardError=recoveryErrors;
    NSError *recoveryLaunchError=nil;
    if(![recovery launchAndReturnError:&recoveryLaunchError]) {
        [self.webView loadHTMLString:@"<h2>DCP update recovery could not start</h2><p>Check platform/UserData/macOS/storage/logs/updater.log before retrying.</p>" baseURL:nil];
        return;
    }
    NSData *recoveryErrorData=[recoveryErrors.fileHandleForReading readDataToEndOfFile];
    [recovery waitUntilExit];
    NSInteger recoveryStatus=recovery.terminationStatus;
    if(recoveryStatus==10) {
        // Recovery rolled the package back. Do not launch the replacement while
        // this old startup process is still alive: its process guard would see
        // two DCP instances and refuse to start the API. A detached helper waits
        // for this exact executable/PID to disappear before reopening the bundle.
        NSString *appExecutable=[NSBundle mainBundle].executablePath ?: @"";
        NSString *appBundle=[NSBundle mainBundle].bundleURL.path ?: @"";
        NSTask *relauncher=[NSTask new];
        relauncher.executableURL=[NSURL fileURLWithPath:@"/bin/bash"];
        relauncher.arguments=@[
            @"-c",
            @"pid=\"$1\"; expected=\"$2\"; app=\"$3\"; while /bin/ps -p \"$pid\" -o command= | /usr/bin/grep -Fq \"$expected\"; do /bin/sleep 0.2; done; /usr/bin/open -n -a \"$app\"",
            @"dcp-recovery-relaunch",
            [NSString stringWithFormat:@"%d",getpid()],
            appExecutable,
            appBundle
        ];
        relauncher.standardInput=[NSFileHandle fileHandleWithNullDevice];
        relauncher.standardOutput=[NSFileHandle fileHandleWithNullDevice];
        relauncher.standardError=[NSFileHandle fileHandleWithNullDevice];
        NSError *relaunchError=nil;
        if(![relauncher launchAndReturnError:&relaunchError]) {
            [self.webView loadHTMLString:@"<h2>DCP recovery completed</h2><p>The previous package was restored, but automatic relaunch could not start. Close this window and reopen DCP.</p>" baseURL:nil];
            return;
        }
        [NSApp terminate:nil];
        return;
    }
    if(recoveryStatus==11) {
        [NSApp terminate:nil];
        return;
    }
    if(recoveryStatus!=0 && recoveryStatus!=12) {
        NSString *details=[[NSString alloc] initWithData:recoveryErrorData encoding:NSUTF8StringEncoding] ?: @"Recovery snapshot retained; inspect updater.log.";
        NSString *safeDetails=[details stringByReplacingOccurrencesOfString:@"<" withString:@"&lt;"];
        [self.webView loadHTMLString:[NSString stringWithFormat:@"<h2>DCP update recovery needs attention</h2><p>%@</p><p>Do not delete DCP-UserData/macOS/storage/updates/backups.</p>",safeDetails] baseURL:nil];
        return;
    }

    NSString *runtimePortPath=[storageDir.path stringByAppendingPathComponent:@"runtime-port.txt"];
    NSString *runtimePidPath=[storageDir.path stringByAppendingPathComponent:@"runtime-pid.txt"];
    [[NSString stringWithFormat:@"%ld\n",(long)self.port] writeToFile:runtimePortPath atomically:YES encoding:NSUTF8StringEncoding error:nil];
    [[NSFileManager defaultManager] setAttributes:@{NSFilePosixPermissions:@0600} ofItemAtPath:runtimePortPath error:nil];
    self.phpTask.standardOutput=handle;
    self.phpTask.standardError=handle;
    NSError *error=nil;
    if([self.phpTask launchAndReturnError:&error]) {
        self.ownsPHP=YES;
        NSString *record=[NSString stringWithFormat:@"%d|%@|%@|%@",self.phpTask.processIdentifier,php,router.path,[NSString stringWithFormat:@"127.0.0.1:%ld",(long)self.port]];
        [record writeToFile:runtimePidPath atomically:YES encoding:NSUTF8StringEncoding error:nil];
        [[NSFileManager defaultManager] setAttributes:@{NSFilePosixPermissions:@0600} ofItemAtPath:runtimePidPath error:nil];

        // Compatibility browser endpoint: keep the documented native port 60776
        // and expose the same DCP UI/API on 60777 for existing local bookmarks.
        // Both listeners are owned by this wrapper and are stopped on app exit.
        const NSInteger aliasPort=60777;
        NSString *aliasListen=[NSString stringWithFormat:@"127.0.0.1:%ld",(long)aliasPort];
        NSString *aliasPidPath=[storageDir.path stringByAppendingPathComponent:@"runtime-alias-pid.txt"];
        int aliasProbe=socket(AF_INET,SOCK_STREAM,0);BOOL aliasAvailable=NO;
        if(aliasProbe>=0){struct sockaddr_in aliasAddress;memset(&aliasAddress,0,sizeof(aliasAddress));aliasAddress.sin_len=sizeof(aliasAddress);aliasAddress.sin_family=AF_INET;aliasAddress.sin_addr.s_addr=htonl(INADDR_LOOPBACK);aliasAddress.sin_port=htons((uint16_t)aliasPort);int aliasResult=connect(aliasProbe,(struct sockaddr *)&aliasAddress,sizeof(aliasAddress));int aliasError=errno;close(aliasProbe);aliasAvailable=(aliasResult<0&&aliasError==ECONNREFUSED);}
        if(!aliasAvailable && [self stopStaleOwnedPHP:php router:router.path listen:aliasListen marker:@"runtime-alias-pid.txt"]) {
            aliasProbe=socket(AF_INET,SOCK_STREAM,0);if(aliasProbe>=0){struct sockaddr_in aliasAddress;memset(&aliasAddress,0,sizeof(aliasAddress));aliasAddress.sin_len=sizeof(aliasAddress);aliasAddress.sin_family=AF_INET;aliasAddress.sin_addr.s_addr=htonl(INADDR_LOOPBACK);aliasAddress.sin_port=htons((uint16_t)aliasPort);int aliasResult=connect(aliasProbe,(struct sockaddr *)&aliasAddress,sizeof(aliasAddress));aliasAvailable=(aliasResult<0&&errno==ECONNREFUSED);close(aliasProbe);}
        }
        if(aliasAvailable){
            self.phpAliasTask=[NSTask new];self.phpAliasTask.executableURL=[NSURL fileURLWithPath:php];
            self.phpAliasTask.arguments=@[@"-d",@"upload_max_filesize=20G",@"-d",@"post_max_size=21G",@"-d",@"max_input_time=0",@"-d",@"max_execution_time=0",@"-S",aliasListen,@"-t",publicDir.path,router.path];
            self.phpAliasTask.currentDirectoryURL=self.platformURL;self.phpAliasTask.environment=environment;
            self.phpAliasTask.standardOutput=handle;self.phpAliasTask.standardError=handle;
            NSError *aliasError=nil;
            if([self.phpAliasTask launchAndReturnError:&aliasError]){self.ownsAliasPHP=YES;[[NSString stringWithFormat:@"%ld\n",(long)aliasPort] writeToFile:[storageDir.path stringByAppendingPathComponent:@"runtime-alias-port.txt"] atomically:YES encoding:NSUTF8StringEncoding error:nil];[[NSString stringWithFormat:@"%d|%@|%@|%@",self.phpAliasTask.processIdentifier,php,router.path,aliasListen] writeToFile:aliasPidPath atomically:YES encoding:NSUTF8StringEncoding error:nil];[[NSFileManager defaultManager] setAttributes:@{NSFilePosixPermissions:@0600} ofItemAtPath:aliasPidPath error:nil];}
            else NSLog(@"DCP compatibility listener 60777 could not start: %@",aliasError.localizedDescription);
        } else NSLog(@"DCP compatibility listener 60777 is owned by another process; leaving it untouched.");
    } else {NSString *msg=[NSString stringWithFormat:@"Unable to start PHP service: %@",error.localizedDescription];[self.webView loadHTMLString:[NSString stringWithFormat:@"<h2>DCP could not start</h2><p>%@</p>",msg] baseURL:nil];self.port=0;}
}
- (void)loadAttempt:(NSInteger)attempt {
    if(self.port<=0) return;
    if(attempt>=60){[self.webView loadHTMLString:@"<html><body style='font:16px -apple-system;padding:40px;background:#f3f6fa;color:#123'><h2>DCP service is not responding</h2><p>Check platform/UserData/macOS/storage/logs/desktop-wrapper.log.</p></body></html>" baseURL:nil];return;}
    NSString *statusURL=[NSString stringWithFormat:@"http://127.0.0.1:%ld/api/status",(long)self.port];
    NSURL *url=[NSURL URLWithString:statusURL];
    [[[NSURLSession sharedSession] dataTaskWithURL:url completionHandler:^(NSData *data,NSURLResponse *response,NSError *error){
        dispatch_async(dispatch_get_main_queue(), ^{
            if([(NSHTTPURLResponse *)response statusCode]==200){
                NSString *homeURL=[NSString stringWithFormat:@"http://127.0.0.1:%ld/",(long)self.port];
                [self.webView loadRequest:[NSURLRequest requestWithURL:[NSURL URLWithString:homeURL]]];
                [self.window makeKeyAndOrderFront:nil];
                [self.window orderFrontRegardless];
                [NSApp activateIgnoringOtherApps:YES];
                [self checkForUpdates];
                if(!self.updateCheckTimer) {
                    self.updateCheckTimer=[NSTimer scheduledTimerWithTimeInterval:300.0 repeats:YES block:^(NSTimer *timer){ [self checkForUpdates]; }];
                }
            } else {
                dispatch_after(dispatch_time(DISPATCH_TIME_NOW,(int64_t)(0.3*NSEC_PER_SEC)),dispatch_get_main_queue(),^{[self loadAttempt:attempt+1];});
            }
        });
    }] resume];
}
- (void)checkForUpdates {
    if(self.phpBinaryPath.length==0 || (self.updateCheckTask && self.updateCheckTask.running) || self.updateApplyTask.running) return;
    NSString *root=self.platformURL.URLByDeletingLastPathComponent.path;
    NSString *script=[self.platformURL URLByAppendingPathComponent:@"scripts/update-macos.php"].path;
    if(![[NSFileManager defaultManager] isReadableFileAtPath:script]) return;
    NSString *version=[[NSBundle mainBundle] objectForInfoDictionaryKey:@"CFBundleShortVersionString"] ?: @"0.0.0";
    NSInteger revision=[[[NSBundle mainBundle] objectForInfoDictionaryKey:@"DCPPackageRevision"] respondsToSelector:@selector(integerValue)]
        ? [[[NSBundle mainBundle] objectForInfoDictionaryKey:@"DCPPackageRevision"] integerValue] : 0;
    dispatch_async(dispatch_get_global_queue(QOS_CLASS_UTILITY,0), ^{
        NSTask *check=[NSTask new];
        self.updateCheckTask=check;
        check.executableURL=[NSURL fileURLWithPath:self.phpBinaryPath];
        check.arguments=@[script,@"--download",@"--root",root,@"--version",version,@"--revision",[NSString stringWithFormat:@"%ld",(long)revision]];
        check.environment=self.phpEnvironment;
        NSPipe *pipe=[NSPipe pipe];
        check.standardOutput=pipe;
        check.standardError=[NSFileHandle fileHandleWithNullDevice];
        NSError *checkError=nil;
        if(![check launchAndReturnError:&checkError]) {
            dispatch_async(dispatch_get_main_queue(), ^{ if(self.updateCheckTask==check) self.updateCheckTask=nil; });
            return;
        }
        NSData *output=[pipe.fileHandleForReading readDataToEndOfFile];
        [check waitUntilExit];
        dispatch_async(dispatch_get_main_queue(), ^{ if(self.updateCheckTask==check) self.updateCheckTask=nil; });
        if(check.terminationStatus!=0 || output.length==0) return;
        NSError *jsonError=nil;
        id response=[NSJSONSerialization JSONObjectWithData:output options:0 error:&jsonError];
        if(jsonError || ![response isKindOfClass:[NSDictionary class]] || ![response[@"available"] boolValue]) return;
        NSDictionary *update=(NSDictionary *)response;
        NSString *updateKey=[NSString stringWithFormat:@"%@|%@", update[@"release_tag"] ?: update[@"version"] ?: @"unknown", update[@"package_revision"] ?: @0];
        dispatch_async(dispatch_get_main_queue(), ^{
            if(!self.window || !self.window.isVisible) return;
            if([self.lastOfferedUpdateKey isEqualToString:updateKey]) return;
            self.lastOfferedUpdateKey=updateKey;
            NSString *latest=[update[@"version"] isKindOfClass:[NSString class]]?update[@"version"]:@"new version";
            NSString *strategy=[update[@"strategy"] isKindOfClass:[NSString class]]?update[@"strategy"]:@"full";
            NSAlert *alert=[NSAlert new];
            alert.messageText=[NSString stringWithFormat:@"DCP %@ is available",latest];
            alert.informativeText=[NSString stringWithFormat:@"A signed %@ update manifest is available. DCP will verify the downloaded package checksum, close, update its application package, preserve your local database and encryption keys, verify the local API, then reopen.",strategy];
            [alert addButtonWithTitle:@"Update now"];
            [alert addButtonWithTitle:@"Later"];
            if([alert runModal]!=NSAlertFirstButtonReturn) return;

            NSTask *updater=[NSTask new];
            self.updateApplyTask=updater;
            updater.executableURL=[NSURL fileURLWithPath:@"/usr/bin/nohup"];
            updater.arguments=@[
                self.phpBinaryPath,script,@"--apply",@"--root",root,
                @"--version",version,@"--revision",[NSString stringWithFormat:@"%ld",(long)revision],
                @"--pid",[NSString stringWithFormat:@"%d",getpid()]
            ];
            updater.environment=self.phpEnvironment;
            updater.standardOutput=[NSFileHandle fileHandleWithNullDevice];
            updater.standardError=[NSFileHandle fileHandleWithNullDevice];
            NSError *launchError=nil;
            if(![updater launchAndReturnError:&launchError]){
                NSAlert *failure=[NSAlert new];
                failure.messageText=@"Could not start the DCP updater";
                failure.informativeText=launchError.localizedDescription ?: @"Unknown error";
                [failure runModal];
                return;
            }
            [NSApp terminate:nil];
        });
    });
}
- (void)applicationWillTerminate:(NSNotification *)notification {
    [self.updateCheckTimer invalidate];
    if(self.phpTask.running && self.desktopControlToken.length>0 && self.port>0){
        NSTask *shutdown=[NSTask new];shutdown.executableURL=[NSURL fileURLWithPath:@"/usr/bin/curl"];
        shutdown.arguments=@[@"--silent",@"--show-error",@"--max-time",@"4",@"-X",@"POST",@"-H",[NSString stringWithFormat:@"X-DCP-Desktop-Token: %@",self.desktopControlToken],[NSString stringWithFormat:@"http://127.0.0.1:%ld/api/desktop/shutdown",(long)self.port]];
        shutdown.standardOutput=[NSFileHandle fileHandleWithNullDevice];shutdown.standardError=[NSFileHandle fileHandleWithNullDevice];
        NSError *shutdownError=nil;if([shutdown launchAndReturnError:&shutdownError]){[shutdown waitUntilExit];}else NSLog(@"DCP managed AI shutdown request failed: %@",shutdownError.localizedDescription);
    }
    self.updateCheckTimer=nil;
    if(self.updateCheckTask && self.updateCheckTask.running) {
        [self.updateCheckTask terminate];
        [self.updateCheckTask waitUntilExit];
    }
    NSString *storage=self.userDataURL.path;
    NSString *portFile=[storage stringByAppendingPathComponent:@"storage/runtime-port.txt"];
    NSString *pidFile=[storage stringByAppendingPathComponent:@"storage/runtime-pid.txt"];
    NSString *aliasPortFile=[storage stringByAppendingPathComponent:@"storage/runtime-alias-port.txt"];
    NSString *aliasPidFile=[storage stringByAppendingPathComponent:@"storage/runtime-alias-pid.txt"];
    // Stop owned listeners before removing their ownership markers. If the app
    // is interrupted mid-shutdown, the next launch can still identify and reap
    // only these exact PHP processes instead of leaving orphaned ports behind.
    if(self.ownsAliasPHP && self.phpAliasTask.running) {[self.phpAliasTask terminate];[self.phpAliasTask waitUntilExit];}
    if(self.ownsPHP && self.phpTask.running) {[self.phpTask terminate];[self.phpTask waitUntilExit];}
    [[NSFileManager defaultManager] removeItemAtPath:portFile error:nil];
    [[NSFileManager defaultManager] removeItemAtPath:pidFile error:nil];
    [[NSFileManager defaultManager] removeItemAtPath:aliasPortFile error:nil];
    [[NSFileManager defaultManager] removeItemAtPath:aliasPidFile error:nil];
    if(self.instanceLockFD>=0){flock(self.instanceLockFD,LOCK_UN);close(self.instanceLockFD);self.instanceLockFD=-1;}
}
- (BOOL)applicationShouldTerminateAfterLastWindowClosed:(NSApplication *)sender { return YES; }
@end

int main(int argc,const char *argv[]){
    @autoreleasepool {
        NSApplication *app=[NSApplication sharedApplication];
        DCPAppDelegate *delegate=[DCPAppDelegate new];
        app.delegate=delegate;
        [app setActivationPolicy:NSApplicationActivationPolicyRegular];
        [app run];
        return 0;
    }
}
