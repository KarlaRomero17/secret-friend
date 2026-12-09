package com.amigosecreto.smsbridge;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.os.Build;

/** Rearranca la pasarela tras reiniciar el teléfono, si estaba activada. */
public class BootReceiver extends BroadcastReceiver {

    @Override
    public void onReceive(Context context, Intent intent) {
        if (!Intent.ACTION_BOOT_COMPLETED.equals(intent.getAction())) {
            return;
        }

        SharedPreferences prefs =
                context.getSharedPreferences(MainActivity.PREFS, Context.MODE_PRIVATE);
        String token = prefs.getString("token", "");
        if (token.isEmpty() || !prefs.getBoolean("autostart", false)) {
            return;
        }

        Intent service = new Intent(context, SmsBridgeService.class)
                .putExtra(MainActivity.EXTRA_TOKEN, token)
                .putExtra(MainActivity.EXTRA_PORT, prefs.getInt("port", 8765));

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            context.startForegroundService(service);
        } else {
            context.startService(service);
        }
    }
}
