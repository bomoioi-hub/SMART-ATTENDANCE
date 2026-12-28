package id.smartattendance.app;

import android.Manifest;
import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.AlertDialog;
import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.graphics.Bitmap;
import android.graphics.Insets;
import android.location.LocationManager;
import android.net.Uri;
import android.net.http.SslError;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.print.PrintAttributes;
import android.print.PrintManager;
import android.provider.Settings;
import android.view.View;
import android.view.WindowInsets;
import android.view.WindowManager;
import android.webkit.CookieManager;
import android.webkit.GeolocationPermissions;
import android.webkit.JavascriptInterface;
import android.webkit.PermissionRequest;
import android.webkit.RenderProcessGoneDetail;
import android.webkit.SslErrorHandler;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Button;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

import java.util.ArrayDeque;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * Membuka aplikasi web SMART ATTENDANCE AI milik institusi. Verifikasi wajah, liveness, dan lokasi tetap diputuskan server;
 * aplikasi ini hanya menyediakan kamera, GPS, unggahan, unduhan, dan pencetakan. Kamera dan lokasi hanya diberikan
 * kepada server yang dipilih pengguna, bukan kepada situs lain.
 */
public class MainActivity extends Activity {
    private static final String CHANGE_SERVER = "id.smartattendance.app.CHANGE_SERVER";
    /** Versi mesin terendah yang mendukung JavaScript aplikasi web. */
    private static final int MIN_ENGINE = 86;
    private static final int REQUEST_FILE = 1;

    private SharedPreferences prefs;
    private WebView web;
    private FrameLayout holder;
    private View panel;
    private ProgressBar progress;
    private Uri server;
    private boolean failed;
    private boolean clearHistory;
    private ValueCallback<Uri[]> fileCallback;

    /** Android hanya melayani satu permintaan izin pada satu waktu, sedangkan halaman dapat meminta lokasi dan kamera bersamaan. */
    private final ArrayDeque<Ask> asks = new ArrayDeque<>();

    private static final class Ask {
        final String[] permissions;
        final Runnable then;

        Ask(String[] permissions, Runnable then) {
            this.permissions = permissions;
            this.then = then;
        }
    }

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        setContentView(R.layout.activity_main);
        prefs = getSharedPreferences("app", MODE_PRIVATE);
        holder = findViewById(R.id.web_holder);
        panel = findViewById(R.id.panel);
        progress = findViewById(R.id.progress);
        applyInsets(findViewById(R.id.root));

        if (!createWeb()) {
            showPanel(getString(R.string.old_webview_title), getString(R.string.no_webview), R.string.update, this::openWebViewStore, 0, null);
            return;
        }
        String saved = prefs.getString("server", null);
        if (BuildConfig.DEBUG && getIntent().hasExtra("server")) {
            saved = getIntent().getStringExtra("server");
        }
        server = saved == null ? null : parseServer(saved);
        if (server == null || CHANGE_SERVER.equals(getIntent().getAction())) {
            showSetup();
        } else {
            start();
        }
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        if (web != null && CHANGE_SERVER.equals(intent.getAction())) {
            showSetup();
        }
    }

    // ---------------------------------------------------------------- Tampilan

    @SuppressWarnings("deprecation")
    private void applyInsets(View root) {
        root.setOnApplyWindowInsetsListener((v, insets) -> {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                Insets i = insets.getInsets(WindowInsets.Type.systemBars() | WindowInsets.Type.displayCutout() | WindowInsets.Type.ime());
                v.setPadding(i.left, i.top, i.right, i.bottom);
                return WindowInsets.CONSUMED;
            }
            v.setPadding(insets.getSystemWindowInsetLeft(), insets.getSystemWindowInsetTop(), insets.getSystemWindowInsetRight(), insets.getSystemWindowInsetBottom());
            return insets.consumeSystemWindowInsets();
        });
    }

    private void showSetup() {
        String current = server != null ? server.toString() : getString(R.string.default_server);
        showPanel(getString(R.string.setup_title), getString(R.string.setup_text), R.string.connect, this::connect,
                server != null ? R.string.cancel : 0, this::start);
        EditText address = findViewById(R.id.address);
        address.setVisibility(View.VISIBLE);
        address.setText(current);
        address.setOnEditorActionListener((v, action, event) -> {
            connect();
            return true;
        });
    }

    private void connect() {
        EditText address = findViewById(R.id.address);
        String input = address.getText().toString().trim();
        Uri uri = parseServer(input);
        if (uri == null) {
            address.setError(getString(input.toLowerCase(Locale.ROOT).startsWith("http://") ? R.string.https_only : R.string.invalid_server));
            return;
        }
        server = uri;
        prefs.edit().putString("server", uri.toString()).apply();
        start();
    }

    private void start() {
        int engine = engineVersion();
        if (engine > 0 && engine < MIN_ENGINE && !prefs.getBoolean("old_ok", false)) {
            showPanel(getString(R.string.old_webview_title), getString(R.string.old_webview_text, engine, MIN_ENGINE), R.string.update, this::openWebViewStore,
                    R.string.proceed, () -> {
                        prefs.edit().putBoolean("old_ok", true).apply();
                        start();
                    });
            return;
        }
        clearHistory = true;
        load(server.toString() + "/");
    }

    private void load(String url) {
        failed = false;
        panel.setVisibility(View.GONE);
        web.setVisibility(View.VISIBLE);
        web.loadUrl(url);
    }

    private void showError(String text) {
        failed = true;
        String url = web.getUrl();
        String again = url != null && isServer(Uri.parse(url)) ? url : server + "/";
        showPanel(getString(R.string.error_title), text, R.string.retry, () -> load(again), R.string.change_server, this::showSetup);
    }

    private void showPanel(String title, String text, int primary, Runnable onPrimary, int secondary, Runnable onSecondary) {
        ((TextView) findViewById(R.id.title)).setText(title);
        ((TextView) findViewById(R.id.text)).setText(text);
        findViewById(R.id.address).setVisibility(View.GONE);
        Button a = findViewById(R.id.primary);
        a.setText(primary);
        a.setOnClickListener(v -> onPrimary.run());
        Button b = findViewById(R.id.secondary);
        b.setVisibility(secondary == 0 ? View.GONE : View.VISIBLE);
        if (secondary != 0) {
            b.setText(secondary);
            b.setOnClickListener(v -> onSecondary.run());
        }
        progress.setVisibility(View.GONE);
        panel.setVisibility(View.VISIBLE);
        if (web != null) {
            web.setVisibility(View.INVISIBLE);
        }
    }

    // ---------------------------------------------------------------- Alamat

    /** Mengambil asal (skema, host, port) dari masukan pengguna; null bila tidak sah atau bukan HTTPS. */
    static Uri parseServer(String input) {
        String text = input.trim();
        if (!text.contains("://")) {
            text = "https://" + text;
        }
        Uri u = Uri.parse(text);
        String host = u.getHost();
        String scheme = u.getScheme() == null ? "" : u.getScheme().toLowerCase(Locale.ROOT);
        boolean local = BuildConfig.DEBUG && "http".equals(scheme) && "localhost".equals(host);
        if (host == null || u.getUserInfo() != null || !host.matches("[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?") || (!"https".equals(scheme) && !local)) {
            return null;
        }
        return Uri.parse(scheme + "://" + host.toLowerCase(Locale.ROOT) + (u.getPort() > 0 ? ":" + u.getPort() : ""));
    }

    private boolean isServer(Uri u) {
        return server != null && u != null && u.getHost() != null
                && server.getScheme().equalsIgnoreCase(u.getScheme())
                && bare(server.getHost()).equals(bare(u.getHost()))
                && port(server) == port(u);
    }

    private static String bare(String host) {
        String h = host.toLowerCase(Locale.ROOT);
        return h.startsWith("www.") ? h.substring(4) : h;
    }

    private static int port(Uri u) {
        return u.getPort() > 0 ? u.getPort() : "http".equalsIgnoreCase(u.getScheme()) ? 80 : 443;
    }

    private void openOutside(Uri uri) {
        String scheme = uri.getScheme() == null ? "" : uri.getScheme().toLowerCase(Locale.ROOT);
        // Skema lain (intent:, file:, content:) tidak pernah diteruskan karena dapat menyasar komponen aplikasi lain.
        if (!scheme.matches("https?|mailto|tel|geo")) {
            return;
        }
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, uri).addCategory(Intent.CATEGORY_BROWSABLE));
        } catch (ActivityNotFoundException e) {
            toast(getString(R.string.no_app));
        }
    }

    // ---------------------------------------------------------------- WebView

    @SuppressLint({"SetJavaScriptEnabled", "AddJavascriptInterface"})
    private boolean createWeb() {
        try {
            web = new WebView(this);
        } catch (RuntimeException e) { // paket WebView tidak ada atau sedang diperbarui
            web = null;
            return false;
        }
        web.setId(R.id.web);
        holder.addView(web, new FrameLayout.LayoutParams(FrameLayout.LayoutParams.MATCH_PARENT, FrameLayout.LayoutParams.MATCH_PARENT));
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setGeolocationEnabled(true);
        s.setMediaPlaybackRequiresUserGesture(false);
        s.setUseWideViewPort(true);
        s.setLoadWithOverviewMode(true);
        s.setBuiltInZoomControls(true);
        s.setDisplayZoomControls(false);
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(false);
        s.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        s.setUserAgentString(s.getUserAgentString() + " SmartAttendanceAndroid/" + BuildConfig.VERSION_NAME);
        CookieManager.getInstance().setAcceptCookie(true);
        CookieManager.getInstance().setAcceptThirdPartyCookies(web, false);
        web.addJavascriptInterface(new Bridge(), "AndroidApp");
        web.setWebViewClient(new Client());
        web.setWebChromeClient(new Chrome());
        web.setDownloadListener((url, agent, disposition, mime, length) -> download(url, agent, disposition, mime));
        return true;
    }

    private int engineVersion() {
        Matcher m = Pattern.compile("Chrome/(\\d+)").matcher(web.getSettings().getUserAgentString());
        return m.find() ? Integer.parseInt(m.group(1)) : 0;
    }

    private void openWebViewStore() {
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse("market://details?id=com.google.android.webview")));
        } catch (ActivityNotFoundException e) {
            openOutside(Uri.parse("https://play.google.com/store/apps/details?id=com.google.android.webview"));
        }
    }

    /** WebView tidak mengenal window.print(); public/js/print.js memanggil jembatan ini. */
    private final class Bridge {
        @JavascriptInterface
        public void print() {
            runOnUiThread(() -> {
                PrintManager pm = (PrintManager) getSystemService(Context.PRINT_SERVICE);
                if (pm != null && web != null && web.getUrl() != null && isServer(Uri.parse(web.getUrl()))) {
                    String title = web.getTitle() == null || web.getTitle().isEmpty() ? getString(R.string.app_name) : web.getTitle();
                    pm.print(title, web.createPrintDocumentAdapter(title), new PrintAttributes.Builder().build());
                }
            });
        }
    }

    private final class Client extends WebViewClient {
        /** Bentuk lama dipakai supaya satu implementasi berlaku dari Android 5; versi barunya meneruskan ke sini. */
        @Override
        @SuppressWarnings("deprecation")
        public boolean shouldOverrideUrlLoading(WebView view, String url) {
            Uri uri = Uri.parse(url);
            if (isServer(uri)) {
                return false;
            }
            openOutside(uri);
            return true;
        }

        @Override
        public void onPageStarted(WebView view, String url, Bitmap icon) {
            getWindow().clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
        }

        @Override
        public void onPageFinished(WebView view, String url) {
            progress.setVisibility(View.GONE);
            if (clearHistory && !failed) {
                clearHistory = false;
                view.clearHistory();
            }
        }

        /** Hanya dipanggil untuk halaman utama. */
        @Override
        @SuppressWarnings("deprecation")
        public void onReceivedError(WebView view, int code, String description, String url) {
            if (code != ERROR_UNSUPPORTED_SCHEME) {
                showError(getString(R.string.error_text, server.getHost(), description));
            }
        }

        @Override
        @SuppressLint("WebViewClientOnReceivedSslError")
        public void onReceivedSslError(WebView view, SslErrorHandler handler, SslError error) {
            handler.cancel();
            if (isServer(Uri.parse(error.getUrl()))) {
                showError(getString(R.string.ssl_text, server.getHost()));
            }
        }

        @Override
        public boolean onRenderProcessGone(WebView view, RenderProcessGoneDetail detail) {
            holder.removeView(view);
            view.destroy();
            web = null;
            recreate();
            return true;
        }
    }

    private final class Chrome extends WebChromeClient {
        @Override
        public void onProgressChanged(WebView view, int value) {
            progress.setProgress(value);
            progress.setVisibility(value < 100 && panel.getVisibility() != View.VISIBLE ? View.VISIBLE : View.GONE);
        }

        @Override
        public void onPermissionRequest(PermissionRequest request) {
            boolean camera = false;
            for (String r : request.getResources()) {
                camera |= PermissionRequest.RESOURCE_VIDEO_CAPTURE.equals(r);
            }
            if (!camera || !isServer(request.getOrigin())) {
                request.deny();
                return;
            }
            ask(new String[]{Manifest.permission.CAMERA}, () -> {
                if (granted(Manifest.permission.CAMERA)) {
                    getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
                    request.grant(new String[]{PermissionRequest.RESOURCE_VIDEO_CAPTURE});
                } else {
                    request.deny();
                    offerSettings(R.string.camera_denied, Settings.ACTION_APPLICATION_DETAILS_SETTINGS);
                }
            });
        }

        @Override
        public void onGeolocationPermissionsShowPrompt(String origin, GeolocationPermissions.Callback callback) {
            if (!isServer(Uri.parse(origin))) {
                callback.invoke(origin, false, false);
                return;
            }
            ask(new String[]{Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION}, () -> {
                boolean fine = granted(Manifest.permission.ACCESS_FINE_LOCATION);
                boolean any = fine || granted(Manifest.permission.ACCESS_COARSE_LOCATION);
                callback.invoke(origin, any, false);
                if (!any) {
                    offerSettings(R.string.location_denied, Settings.ACTION_APPLICATION_DETAILS_SETTINGS);
                } else if (!locationOn()) {
                    offerSettings(R.string.location_off, Settings.ACTION_LOCATION_SOURCE_SETTINGS);
                } else if (!fine) {
                    offerSettings(R.string.location_coarse, Settings.ACTION_APPLICATION_DETAILS_SETTINGS);
                }
            });
        }

        @Override
        public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
            if (fileCallback != null) {
                fileCallback.onReceiveValue(null);
            }
            fileCallback = callback;
            List<String> types = new ArrayList<>();
            for (String t : params.getAcceptTypes()) {
                if (t.contains("/")) {
                    types.add(t);
                }
            }
            Intent i = new Intent(Intent.ACTION_GET_CONTENT).addCategory(Intent.CATEGORY_OPENABLE).setType(types.size() == 1 ? types.get(0) : "*/*");
            if (types.size() > 1) {
                i.putExtra(Intent.EXTRA_MIME_TYPES, types.toArray(new String[0]));
            }
            i.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, params.getMode() == FileChooserParams.MODE_OPEN_MULTIPLE);
            try {
                startActivityForResult(i, REQUEST_FILE);
            } catch (ActivityNotFoundException e) {
                fileCallback = null;
                toast(getString(R.string.no_app));
                return false;
            }
            return true;
        }
    }

    @Override
    protected void onActivityResult(int request, int result, Intent data) {
        super.onActivityResult(request, result, data);
        if (request != REQUEST_FILE || fileCallback == null) {
            return;
        }
        Uri[] uris = null;
        if (result == RESULT_OK && data != null) {
            if (data.getClipData() != null) {
                uris = new Uri[data.getClipData().getItemCount()];
                for (int i = 0; i < uris.length; i++) {
                    uris[i] = data.getClipData().getItemAt(i).getUri();
                }
            } else if (data.getData() != null) {
                uris = new Uri[]{data.getData()};
            }
        }
        fileCallback.onReceiveValue(uris);
        fileCallback = null;
    }

    // ---------------------------------------------------------------- Unduhan

    private void download(String url, String agent, String disposition, String mime) {
        Uri uri = Uri.parse(url);
        if (!isServer(uri)) {
            openOutside(uri);
            return;
        }
        Runnable go = () -> {
            try {
                String name = URLUtil.guessFileName(url, disposition, mime);
                DownloadManager.Request r = new DownloadManager.Request(uri);
                String cookie = CookieManager.getInstance().getCookie(url);
                if (cookie != null) {
                    r.addRequestHeader("Cookie", cookie);
                }
                r.addRequestHeader("User-Agent", agent);
                r.setTitle(name);
                r.setMimeType(mime);
                r.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
                r.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name);
                ((DownloadManager) getSystemService(Context.DOWNLOAD_SERVICE)).enqueue(r);
                toast(getString(R.string.downloading, name));
            } catch (RuntimeException e) { // penyimpanan tidak tersedia, izin ditolak, atau pengelola unduhan dimatikan
                toast(getString(R.string.download_failed));
            }
        };
        if (Build.VERSION.SDK_INT <= Build.VERSION_CODES.P) {
            ask(new String[]{Manifest.permission.WRITE_EXTERNAL_STORAGE}, go);
        } else {
            go.run();
        }
    }

    // ---------------------------------------------------------------- Izin

    private boolean granted(String permission) {
        return checkPermission(permission, android.os.Process.myPid(), android.os.Process.myUid()) == PackageManager.PERMISSION_GRANTED;
    }

    private void ask(String[] permissions, Runnable then) {
        if (granted(permissions[0]) || Build.VERSION.SDK_INT < Build.VERSION_CODES.M) {
            then.run();
            return;
        }
        asks.add(new Ask(permissions, then));
        if (asks.size() == 1) {
            requestPermissions(permissions, 10);
        }
    }

    @Override
    public void onRequestPermissionsResult(int code, String[] permissions, int[] results) {
        super.onRequestPermissionsResult(code, permissions, results);
        Ask done = asks.poll();
        if (done != null) {
            done.then.run();
        }
        if (!asks.isEmpty() && Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            requestPermissions(asks.peek().permissions, 10);
        }
    }

    private boolean locationOn() {
        LocationManager lm = (LocationManager) getSystemService(Context.LOCATION_SERVICE);
        return lm == null || lm.isProviderEnabled(LocationManager.GPS_PROVIDER) || lm.isProviderEnabled(LocationManager.NETWORK_PROVIDER);
    }

    private void offerSettings(int message, String action) {
        if (isFinishing()) {
            return;
        }
        new AlertDialog.Builder(this).setMessage(message).setNegativeButton(R.string.cancel, null)
                .setPositiveButton(R.string.settings, (d, w) -> {
                    Intent i = new Intent(action);
                    if (Settings.ACTION_APPLICATION_DETAILS_SETTINGS.equals(action)) {
                        i.setData(Uri.fromParts("package", getPackageName(), null));
                    }
                    try {
                        startActivity(i);
                    } catch (ActivityNotFoundException e) {
                        toast(getString(R.string.no_app));
                    }
                }).show();
    }

    private void toast(String text) {
        Toast.makeText(this, text, Toast.LENGTH_LONG).show();
    }

    // ---------------------------------------------------------------- Siklus hidup

    @Override
    @SuppressWarnings("deprecation")
    @SuppressLint("GestureBackNavigation")
    public void onBackPressed() {
        if (web == null || panel.getVisibility() == View.VISIBLE) {
            super.onBackPressed();
        } else if (web.canGoBack()) {
            web.goBack();
        } else {
            CharSequence[] items = {getString(R.string.reload), getString(R.string.change_server), getString(R.string.exit)};
            new AlertDialog.Builder(this).setTitle(server.getHost()).setItems(items, (d, which) -> {
                if (which == 0) {
                    web.reload();
                } else if (which == 1) {
                    showSetup();
                } else {
                    finish();
                }
            }).show();
        }
    }

    @Override
    protected void onPause() {
        super.onPause();
        if (web != null) {
            web.onPause();
            CookieManager.getInstance().flush();
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (web != null) {
            web.onResume();
        }
    }

    @Override
    protected void onDestroy() {
        if (web != null) {
            holder.removeView(web);
            web.destroy();
            web = null;
        }
        super.onDestroy();
    }
}
