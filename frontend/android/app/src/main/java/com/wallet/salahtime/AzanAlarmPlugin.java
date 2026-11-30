package com.wallet.salahtime;

import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.media.AudioAttributes;
import android.media.MediaPlayer;
import android.net.Uri;
import android.os.Build;
import android.provider.Settings;

import com.getcapacitor.JSArray;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;

import org.json.JSONArray;
import org.json.JSONObject;

/**
 * CR-017 bridge: JS hands over the salah azan alarms; Android rings them as alarms (full-screen when
 * locked, heads-up with Stop when in use).
 */
@CapacitorPlugin(name = "AzanAlarm")
public class AzanAlarmPlugin extends Plugin {

    /** Azan picker preview (CR-032): plays res/raw on the media stream, so the APK needs no web copy of the mp3s. */
    private MediaPlayer previewPlayer;

    /** { sound: raw resource name without extension, e.g. "adhan_makkah" }. Emits "previewEnded" when it finishes. */
    @PluginMethod
    public void preview(PluginCall call) {
        String sound = call.getString("sound", "");
        int resId = sound == null || sound.isEmpty()
                ? 0
                : getContext().getResources().getIdentifier(sound, "raw", getContext().getPackageName());
        if (resId == 0) {
            call.reject("Unknown azan sound: " + sound);
            return;
        }
        releasePreview();
        try {
            MediaPlayer player = new MediaPlayer();
            player.setAudioAttributes(new AudioAttributes.Builder()
                    .setUsage(AudioAttributes.USAGE_MEDIA)
                    .setContentType(AudioAttributes.CONTENT_TYPE_MUSIC)
                    .build());
            player.setDataSource(getContext(), Uri.parse("android.resource://" + getContext().getPackageName() + "/" + resId));
            player.setOnCompletionListener(done -> {
                releasePreview();
                notifyListeners("previewEnded", new JSObject());
            });
            player.prepare();
            player.start();
            previewPlayer = player;
            call.resolve();
        } catch (Exception error) {
            releasePreview();
            call.reject("Unable to play the azan preview", error);
        }
    }

    @PluginMethod
    public void stopPreview(PluginCall call) {
        releasePreview();
        call.resolve();
    }

    private void releasePreview() {
        if (previewPlayer != null) {
            try {
                previewPlayer.stop();
            } catch (IllegalStateException ignored) {
                // not started yet
            }
            previewPlayer.release();
            previewPlayer = null;
        }
    }

    @Override
    protected void handleOnDestroy() {
        releasePreview();
        super.handleOnDestroy();
    }

    /** { alarms: [{ id, at (ms), title, body, city, timeLabel, sound, stopLabel, swipeLabel }] } — replaces all. */
    @PluginMethod
    public void schedule(PluginCall call) {
        JSArray alarms = call.getArray("alarms", new JSArray());
        AzanAlarmScheduler.replaceAll(getContext(), alarms == null ? new JSONArray() : alarms);
        JSObject result = new JSObject();
        result.put("count", AzanAlarmScheduler.count(getContext()));
        call.resolve(result);
    }

    /** The azan alarms still waiting to ring: [{ id, at, title }]. */
    @PluginMethod
    public void list(PluginCall call) {
        JSONArray stored = AzanAlarmScheduler.stored(getContext());
        JSArray alarms = new JSArray();
        for (int i = 0; i < stored.length(); i++) {
            JSONObject alarm = stored.optJSONObject(i);
            if (alarm != null) {
                JSObject item = new JSObject();
                item.put("id", alarm.optInt("id"));
                item.put("at", alarm.optLong("at"));
                item.put("title", alarm.optString("title"));
                alarms.put(item);
            }
        }
        JSObject result = new JSObject();
        result.put("alarms", alarms);
        call.resolve(result);
    }

    @PluginMethod
    public void cancelAll(PluginCall call) {
        AzanAlarmScheduler.cancelAll(getContext());
        call.resolve();
    }

    /**
     * Rings one alarm (Settings → Test azan). delayMs > 0: scheduled through AlarmManager like a real azan,
     * so the screen can be turned off first; 0: rings now.
     */
    @PluginMethod
    public void test(PluginCall call) {
        JSObject alarm = call.getObject("alarm", new JSObject());
        // JS numbers arrive as Integer and PluginCall.getLong() returns the default for those: read the raw value.
        long delayMs = Math.max(0L, call.getData().optLong("delayMs", 0L));
        try {
            JSONObject payload = new JSONObject(alarm.toString());
            payload.put("id", 77999);
            payload.put("at", System.currentTimeMillis() + delayMs);
            if (delayMs > 0) {
                AzanAlarmScheduler.armOnce(getContext(), payload);
            } else {
                AzanAlarmService.start(getContext(), payload.toString());
            }
            call.resolve();
        } catch (Exception error) {
            call.reject("Unable to start the azan alarm", error);
        }
    }

    @PluginMethod
    public void stop(PluginCall call) {
        AzanAlarmService.stop(getContext());
        call.resolve();
    }

    /** Android 14+: whether the app may show the full-screen alarm over the lock screen. */
    @PluginMethod
    public void getFullScreenStatus(PluginCall call) {
        JSObject result = new JSObject();
        result.put("allowed", canUseFullScreenIntent());
        call.resolve(result);
    }

    @PluginMethod
    public void openFullScreenSettings(PluginCall call) {
        if (Build.VERSION.SDK_INT >= 34) {
            Intent intent = new Intent(Settings.ACTION_MANAGE_APP_USE_FULL_SCREEN_INTENT)
                    .setData(Uri.parse("package:" + getContext().getPackageName()))
                    .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            try {
                getContext().startActivity(intent);
            } catch (ActivityNotFoundException error) {
                getContext().startActivity(new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS)
                        .setData(Uri.parse("package:" + getContext().getPackageName()))
                        .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
            }
        }
        call.resolve();
    }

    private boolean canUseFullScreenIntent() {
        return AzanAlarmService.canUseFullScreenIntent(getContext());
    }

    /** CR-032: the web app calls this when its first screen is ready; lets the launch splash go. */
    @PluginMethod
    public void appReady(PluginCall call) {
        MainActivity.appReady = true;
        call.resolve();
    }
}
