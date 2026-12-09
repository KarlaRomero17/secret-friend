package com.amigosecreto.smsbridge;

import android.Manifest;
import android.app.Activity;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.net.wifi.WifiManager;
import android.os.Build;
import android.os.Bundle;
import android.text.format.Formatter;
import android.widget.Button;
import android.widget.EditText;
import android.widget.TextView;
import android.widget.Toast;

import java.net.Inet4Address;
import java.net.NetworkInterface;
import java.util.Enumeration;

public class MainActivity extends Activity {

    public static final String PREFS = "sms_bridge_config";
    public static final String EXTRA_TOKEN = "token";
    public static final String EXTRA_PORT = "port";
    private static final int REQUEST_SEND_SMS = 1001;

    private EditText tokenInput;
    private EditText portInput;
    private TextView statusText;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_main);

        tokenInput = findViewById(R.id.tokenInput);
        portInput = findViewById(R.id.portInput);
        statusText = findViewById(R.id.statusText);
        Button permissionButton = findViewById(R.id.permissionButton);
        Button startButton = findViewById(R.id.startButton);
        Button stopButton = findViewById(R.id.stopButton);

        SharedPreferences prefs = getSharedPreferences(PREFS, MODE_PRIVATE);
        tokenInput.setText(prefs.getString("token", ""));
        portInput.setText(String.valueOf(prefs.getInt("port", 8765)));

        permissionButton.setOnClickListener(v -> requestSmsPermission());
        startButton.setOnClickListener(v -> startGateway());
        stopButton.setOnClickListener(v -> {
            prefs().edit().putBoolean("autostart", false).apply();
            stopService(new Intent(this, SmsBridgeService.class));
            refreshStatus();
        });

        refreshStatus();
    }

    @Override
    protected void onResume() {
        super.onResume();
        refreshStatus();
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] grantResults) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults);
        if (requestCode == REQUEST_SEND_SMS) {
            boolean granted = grantResults.length > 0
                    && grantResults[0] == PackageManager.PERMISSION_GRANTED;
            Toast.makeText(this,
                    granted ? "Permiso de SMS concedido" : "Sin permiso de SMS la pasarela no podrá enviar",
                    Toast.LENGTH_LONG).show();
            refreshStatus();
        }
    }

    private SharedPreferences prefs() {
        return getSharedPreferences(PREFS, MODE_PRIVATE);
    }

    private void requestSmsPermission() {
        if (checkSelfPermission(Manifest.permission.SEND_SMS) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(new String[]{Manifest.permission.SEND_SMS}, REQUEST_SEND_SMS);
        } else {
            Toast.makeText(this, "El permiso de SMS ya está concedido", Toast.LENGTH_SHORT).show();
        }
    }

    private void startGateway() {
        String token = tokenInput.getText().toString().trim();
        if (token.isEmpty()) {
            Toast.makeText(this, "Escribe el token (el mismo SMS_GATEWAY_TOKEN del backend)", Toast.LENGTH_LONG).show();
            return;
        }
        int port;
        try {
            port = Integer.parseInt(portInput.getText().toString().trim());
        } catch (NumberFormatException e) {
            port = 8765;
        }

        prefs().edit()
                .putString("token", token)
                .putInt("port", port)
                .putBoolean("autostart", true)
                .apply();

        Intent intent = new Intent(this, SmsBridgeService.class)
                .putExtra(EXTRA_TOKEN, token)
                .putExtra(EXTRA_PORT, port);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            startForegroundService(intent);
        } else {
            startService(intent);
        }
        refreshStatus();
    }

    private void refreshStatus() {
        boolean hasPermission = checkSelfPermission(Manifest.permission.SEND_SMS)
                == PackageManager.PERMISSION_GRANTED;
        String ip = localIpv4();
        String wifiInfo = "";
        try {
            WifiManager wifi = (WifiManager) getApplicationContext().getSystemService(WIFI_SERVICE);
            if (wifi != null && wifi.getConnectionInfo() != null) {
                wifiInfo = "\nRed Wi-Fi: " + wifi.getConnectionInfo().getSSID();
            }
        } catch (Exception ignored) {
        }
        statusText.setText(
                "Permiso de SMS: " + (hasPermission ? "concedido" : "NO concedido") + "\n"
                        + "IP local de este teléfono: " + ip + wifiInfo + "\n\n"
                        + "En backend/.env usa:\n"
                        + "SMS_GATEWAY_URL=http://" + ip + ":" + portInput.getText().toString().trim() + "/send\n"
                        + "SMS_GATEWAY_MODE=live\n\n"
                        + "Si el servicio no estaba iniciado, toca «Iniciar pasarela». "
                        + "Excluye esta app de la optimización de batería para que no se duerma.");
    }

    private String localIpv4() {
        try {
            Enumeration<NetworkInterface> interfaces = NetworkInterface.getNetworkInterfaces();
            while (interfaces.hasMoreElements()) {
                NetworkInterface ni = interfaces.nextElement();
                if (!ni.isUp() || ni.isLoopback() || ni.isVirtual()) {
                    continue;
                }
                Enumeration<java.net.InetAddress> addresses = ni.getInetAddresses();
                while (addresses.hasMoreElements()) {
                    java.net.InetAddress address = addresses.nextElement();
                    if (address instanceof Inet4Address && !address.isLoopbackAddress()) {
                        return address.getHostAddress();
                    }
                }
            }
        } catch (Exception ignored) {
        }
        try {
            WifiManager wifi = (WifiManager) getApplicationContext().getSystemService(WIFI_SERVICE);
            if (wifi != null) {
                return Formatter.formatIpAddress(wifi.getConnectionInfo().getIpAddress());
            }
        } catch (Exception ignored) {
        }
        return "desconocida";
    }
}
