package tech.optisync.gudang

import android.content.Context
import android.speech.tts.TextToSpeech
import java.util.Locale

/**
 * Pengeras suara (text-to-speech) untuk mengucapkan hasil scan, mis. nama ekspedisi saat serah terima,
 * supaya petugas tidak perlu melihat layar. Mesin TTS disiapkan sekali; ucapan yang datang sebelum
 * mesin siap disimpan lalu diucapkan begitu siap. Bahasa Indonesia bila terpasang di HP, kalau tidak
 * memakai bahasa bawaan HP.
 */
class Speech(context: Context) {
    private var ready = false
    private var pending: String? = null
    private var engine: TextToSpeech? = null

    init {
        engine = TextToSpeech(context.applicationContext) { status ->
            if (status != TextToSpeech.SUCCESS) {
                engine = null
                return@TextToSpeech
            }
            val tts = engine ?: return@TextToSpeech
            val indonesian = Locale("id", "ID")
            val available = tts.isLanguageAvailable(indonesian)
            if (available >= TextToSpeech.LANG_AVAILABLE) tts.language = indonesian
            tts.setSpeechRate(1.05f)
            ready = true
            pending?.let { speak(it) }
            pending = null
        }
    }

    /** Ucapan baru memotong yang sedang berjalan supaya scan beruntun tidak mengantre. */
    fun speak(text: String) {
        val value = text.trim()
        if (value.isEmpty()) return
        val tts = engine
        if (tts == null || !ready) {
            pending = value
            return
        }
        tts.speak(value, TextToSpeech.QUEUE_FLUSH, null, "optima-speech")
    }

    fun shutdown() {
        engine?.stop()
        engine?.shutdown()
        engine = null
        ready = false
    }
}
