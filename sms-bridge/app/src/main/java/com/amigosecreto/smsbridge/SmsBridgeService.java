package com.amigosecreto.smsbridge;

import android.Manifest;
import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.Service;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.os.Build;
import android.os.IBinder;
import android.telephony.SmsManager;
import android.util.Log;

import org.json.JSONObject;

import java.io.BufferedInputStream;
import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.InetAddress;
import java.net.ServerSocket;
import java.net.Socket;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.util.ArrayList;
import java.util.HashSet;
import java.util.Set;
import java.util.UUID;
import java.util.concurrent.CountDownLatch;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.concurrent.TimeUnit;
import java.util.concurrent.atomic.AtomicBoolean;
import java.util.concurrent.atomic.AtomicInteger;

/**
 * Pasarela SMS mínima: servidor HTTP en la red local que envía SMS con
 * la SIM de este teléfono. Solo acepta clientes de IPs privadas o
 * loopback y exige un token Bearer. Nunca exponer a internet.
 */
public class SmsBridgeService extends Service {

    private static final String TAG = "SmsBridge";
    private static final String CHANNEL_ID = "sms_bridge";
    private static final String SENT_ACTION = "com.amigosecreto.smsbridge.SMS_SENT";
    private static final int MAX_BODY_BYTES = 8192;
    private static final int MAX_MESSAGE_CHARS = 320;
    private static final int SENT_TIMEOUT_SECONDS = 20;

    private final Set<String> inProgress = new HashSet<>();
    private final Object idempotencyLock = new Object();

    private ServerSocket serverSocket;
    private ExecutorService executor;
    private Thread acceptThread;
    private volatile boolean running = false;
    private String expectedToken = "";
    private int listenPort = 8765;

    @Override
    public IBinder onBind(Intent intent) {
        return null;
    }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        if (intent != null) {
            expectedToken = intent.getStringExtra(MainActivity.EXTRA_TOKEN);
            if (expectedToken == null || expectedToken.isEmpty()) {
                expectedToken = prefs().getString("token", "");
            }
            listenPort = intent.getIntExtra(MainActivity.EXTRA_PORT, prefs().getInt("port", 8765));
        }

        startForegroundNotification();

        if (!running) {
            running = true;
            executor = Executors.newFixedThreadPool(4);
            acceptThread = new Thread(this::acceptLoop, "sms-bridge-accept");
            acceptThread.start();
            Log.i(TAG, "Pasarela iniciada en puerto " + listenPort);
        }

        return START_STICKY;
    }

    @Override
    public void onDestroy() {
        running = false;
        closeQuietly(serverSocket);
        if (executor != null) {
            executor.shutdownNow();
        }
        super.onDestroy();
    }

    private SharedPreferences prefs() {
        return getSharedPreferences(MainActivity.PREFS, MODE_PRIVATE);
    }

    private SharedPreferences sentPrefs() {
        // Registra idempotency_key -> provider_message_id de forma persistente.
        return getSharedPreferences("sms_bridge_sent", MODE_PRIVATE);
    }

    private void startForegroundNotification() {
        NotificationManager manager =
                (NotificationManager) getSystemService(Context.NOTIFICATION_SERVICE);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O && manager != null) {
            NotificationChannel channel = new NotificationChannel(
                    CHANNEL_ID, "Pasarela SMS", NotificationManager.IMPORTANCE_LOW);
            manager.createNotificationChannel(channel);
        }

        Notification notification = new Notification.Builder(this, CHANNEL_ID)
                .setContentTitle("Pasarela SMS activa")
                .setContentText("Escuchando en el puerto " + listenPort + " (solo red local)")
                .setSmallIcon(android.R.drawable.ic_menu_send)
                .setOngoing(true)
                .build();

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            // Tipo declarado en el manifiesto (dataSync, API 34+).
            startForeground(1, notification,
                    android.content.pm.ServiceInfo.FOREGROUND_SERVICE_TYPE_DATA_SYNC);
        } else {
            startForeground(1, notification);
        }
    }

    private void acceptLoop() {
        try {
            serverSocket = new ServerSocket(listenPort);
        } catch (IOException e) {
            Log.e(TAG, "No se pudo abrir el puerto " + listenPort, e);
            running = false;
            return;
        }

        while (running) {
            try {
                Socket client = serverSocket.accept();
                executor.execute(() -> handleClient(client));
            } catch (IOException e) {
                if (running) {
                    Log.e(TAG, "Error aceptando conexión", e);
                }
                break;
            }
        }
    }

    private void handleClient(Socket client) {
        try (Socket socket = client) {
            socket.setSoTimeout(10000);
            InetAddress remote = socket.getInetAddress();

            if (!isPrivateOrLoopback(remote)) {
                writeJson(socket, 403, "{\"error\":\"forbidden\"}");
                return;
            }

            HttpRequest request = readRequest(socket.getInputStream());
            if (request == null) {
                writeJson(socket, 400, "{\"error\":\"bad_request\"}");
                return;
            }

            if (!"POST".equals(request.method) || !"/send".equals(request.path)) {
                writeJson(socket, 404, "{\"error\":\"not_found\"}");
                return;
            }

            if (!isAuthorized(request)) {
                writeJson(socket, 401, "{\"error\":\"unauthorized\"}");
                return;
            }

            JSONObject body;
            try {
                body = new JSONObject(request.body);
            } catch (Exception e) {
                writeJson(socket, 400, "{\"error\":\"invalid_json\"}");
                return;
            }

            String to = body.optString("to", "").trim();
            String message = body.optString("message", "");
            String idempotencyKey = body.optString("idempotency_key", "").trim();
            long notificationId = body.optLong("notification_id", -1);

            if (to.isEmpty() || message.isEmpty() || idempotencyKey.isEmpty()) {
                writeJson(socket, 400, "{\"error\":\"missing_fields\"}");
                return;
            }
            if (message.length() > MAX_MESSAGE_CHARS) {
                writeJson(socket, 400, "{\"error\":\"message_too_long\"}");
                return;
            }

            SendOutcome outcome = sendOnce(to, message, idempotencyKey);

            if (outcome.providerMessageId != null) {
                writeJson(socket, 200, "{\"status\":\"sent\",\"provider_message_id\":"
                        + JSONObject.quote(outcome.providerMessageId) + "}");
            } else if (outcome.inProgress) {
                writeJson(socket, 503, "{\"error\":\"send_in_progress\"}");
            } else {
                writeJson(socket, 503, "{\"error\":"
                        + JSONObject.quote(outcome.error) + "}");
            }

            Log.i(TAG, "notification_id=" + notificationId
                    + " status=" + (outcome.providerMessageId != null ? "sent" : "failed")
                    + " provider_message_id=" + outcome.providerMessageId
                    + " phone_last4=" + last4(to));
        } catch (Exception e) {
            Log.e(TAG, "Error atendiendo petición", e);
        }
    }

    private boolean isPrivateOrLoopback(InetAddress address) {
        return address != null
                && (address.isLoopbackAddress() || address.isSiteLocalAddress());
    }

    private boolean isAuthorized(HttpRequest request) {
        String header = request.headers.getOrDefault("authorization", "");
        String expected = "Bearer " + expectedToken;
        if (expectedToken.isEmpty() || !header.startsWith("Bearer ")) {
            return false;
        }
        return MessageDigest.isEqual(
                header.getBytes(StandardCharsets.UTF_8),
                expected.getBytes(StandardCharsets.UTF_8));
    }

    private SendOutcome sendOnce(String to, String message, String idempotencyKey) {
        synchronized (idempotencyLock) {
            String existing = sentPrefs().getString(idempotencyKey, null);
            if (existing != null) {
                // Reintento tras un timeout: no duplicar el SMS.
                return SendOutcome.sent(existing);
            }
            if (inProgress.contains(idempotencyKey)) {
                return SendOutcome.inProgress();
            }
            inProgress.add(idempotencyKey);
        }

        try {
            if (checkSelfPermission(Manifest.permission.SEND_SMS)
                    != PackageManager.PERMISSION_GRANTED) {
                return SendOutcome.failed("permission_denied");
            }

            String result = dispatchSms(to, message);
            if (result != null) {
                return SendOutcome.failed(result);
            }

            String providerMessageId = "sms-" + UUID.randomUUID();
            sentPrefs().edit().putString(idempotencyKey, providerMessageId).commit();
            return SendOutcome.sent(providerMessageId);
        } finally {
            synchronized (idempotencyLock) {
                inProgress.remove(idempotencyKey);
            }
        }
    }

    /**
     * Envía el SMS y espera la confirmación del radio. Devuelve null si
     * salió bien, o un código de error corto en caso contrario.
     */
    private String dispatchSms(String to, String message) {
        SmsManager smsManager = getSystemService(SmsManager.class);
        if (smsManager == null) {
            return "sms_manager_unavailable";
        }

        ArrayList<String> parts = smsManager.divideMessage(message);
        if (parts == null || parts.isEmpty()) {
            return "empty_message";
        }

        int partCount = parts.size();
        CountDownLatch latch = new CountDownLatch(partCount);
        AtomicInteger failures = new AtomicInteger(0);
        AtomicBoolean timedOut = new AtomicBoolean(false);

        BroadcastReceiver receiver = new BroadcastReceiver() {
            @Override
            public void onReceive(Context context, Intent intent) {
                if (getResultCode() != android.app.Activity.RESULT_OK) {
                    failures.incrementAndGet();
                }
                latch.countDown();
            }
        };

        IntentFilter filter = new IntentFilter(SENT_ACTION);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            registerReceiver(receiver, filter, RECEIVER_NOT_EXPORTED);
        } else {
            registerReceiver(receiver, filter);
        }

        try {
            ArrayList<PendingIntent> sentIntents = new ArrayList<>();
            for (int i = 0; i < partCount; i++) {
                Intent sentIntent = new Intent(SENT_ACTION)
                        .putExtra("part", i)
                        .setPackage(getPackageName());
                int flags = PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE;
                sentIntents.add(PendingIntent.getBroadcast(
                        this, (int) (System.currentTimeMillis() % 100000) * 10 + i, sentIntent, flags));
            }

            if (partCount == 1) {
                smsManager.sendTextMessage(to, null, message, sentIntents.get(0), null);
            } else {
                smsManager.sendMultipartTextMessage(to, null, parts, sentIntents, null);
            }

            boolean completed;
            try {
                completed = latch.await(SENT_TIMEOUT_SECONDS, TimeUnit.SECONDS);
            } catch (InterruptedException e) {
                Thread.currentThread().interrupt();
                return "interrupted";
            }
            if (!completed) {
                timedOut.set(true);
                return "radio_timeout";
            }
            return failures.get() > 0 ? "radio_error" : null;
        } catch (Exception e) {
            Log.e(TAG, "Error enviando SMS", e);
            return "send_exception";
        } finally {
            try {
                unregisterReceiver(receiver);
            } catch (Exception ignored) {
            }
        }
    }

    private HttpRequest readRequest(InputStream rawInput) throws IOException {
        BufferedInputStream input = new BufferedInputStream(rawInput);
        ByteArrayOutputStream headerBuffer = new ByteArrayOutputStream();
        int state = 0; // busca \r\n\r\n
        int b;
        while ((b = input.read()) != -1) {
            headerBuffer.write(b);
            if (state == 0 && b == '\r') state = 1;
            else if (state == 1 && b == '\n') state = 2;
            else if (state == 2 && b == '\r') state = 3;
            else if (state == 3 && b == '\n') break;
            else state = (b == '\r') ? 1 : 0;
            if (headerBuffer.size() > 8192) {
                return null;
            }
        }
        if (b == -1 && headerBuffer.size() == 0) {
            return null;
        }

        String headerText = headerBuffer.toString(StandardCharsets.UTF_8.name());
        String[] lines = headerText.split("\r\n");
        if (lines.length == 0) {
            return null;
        }

        String[] requestLine = lines[0].trim().split("\\s+");
        if (requestLine.length < 2) {
            return null;
        }

        HttpRequest request = new HttpRequest();
        request.method = requestLine[0];
        String target = requestLine[1];
        int queryIndex = target.indexOf('?');
        request.path = queryIndex >= 0 ? target.substring(0, queryIndex) : target;

        int contentLength = 0;
        for (int i = 1; i < lines.length; i++) {
            int colon = lines[i].indexOf(':');
            if (colon <= 0) {
                continue;
            }
            String name = lines[i].substring(0, colon).trim().toLowerCase();
            String value = lines[i].substring(colon + 1).trim();
            request.headers.put(name, value);
            if ("content-length".equals(name)) {
                try {
                    contentLength = Integer.parseInt(value);
                } catch (NumberFormatException ignored) {
                }
            }
        }

        if (contentLength < 0 || contentLength > MAX_BODY_BYTES) {
            return null;
        }

        byte[] bodyBytes = new byte[contentLength];
        int offset = 0;
        while (offset < contentLength) {
            int read = input.read(bodyBytes, offset, contentLength - offset);
            if (read == -1) {
                break;
            }
            offset += read;
        }
        request.body = new String(bodyBytes, 0, offset, StandardCharsets.UTF_8);
        return request;
    }

    private void writeJson(Socket socket, int status, String json) throws IOException {
        String reason = switch (status) {
            case 200 -> "OK";
            case 400 -> "Bad Request";
            case 401 -> "Unauthorized";
            case 403 -> "Forbidden";
            case 404 -> "Not Found";
            default -> "Service Unavailable";
        };
        byte[] body = json.getBytes(StandardCharsets.UTF_8);
        String head = "HTTP/1.1 " + status + " " + reason + "\r\n"
                + "Content-Type: application/json\r\n"
                + "Content-Length: " + body.length + "\r\n"
                + "Connection: close\r\n"
                + "\r\n";
        OutputStream out = socket.getOutputStream();
        out.write(head.getBytes(StandardCharsets.UTF_8));
        out.write(body);
        out.flush();
    }

    private String last4(String phone) {
        String digits = phone.replaceAll("\\D", "");
        return digits.length() <= 4 ? digits : digits.substring(digits.length() - 4);
    }

    private void closeQuietly(ServerSocket socket) {
        if (socket != null) {
            try {
                socket.close();
            } catch (IOException ignored) {
            }
        }
    }

    private static class HttpRequest {
        String method = "";
        String path = "";
        String body = "";
        final java.util.Map<String, String> headers = new java.util.HashMap<>();
    }

    private static class SendOutcome {
        final String providerMessageId;
        final String error;
        final boolean inProgress;

        private SendOutcome(String providerMessageId, String error, boolean inProgress) {
            this.providerMessageId = providerMessageId;
            this.error = error;
            this.inProgress = inProgress;
        }

        static SendOutcome sent(String providerMessageId) {
            return new SendOutcome(providerMessageId, null, false);
        }

        static SendOutcome failed(String error) {
            return new SendOutcome(null, error, false);
        }

        static SendOutcome inProgress() {
            return new SendOutcome(null, "send_in_progress", true);
        }
    }
}
