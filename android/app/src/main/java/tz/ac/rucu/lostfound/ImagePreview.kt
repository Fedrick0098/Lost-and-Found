package tz.ac.rucu.lostfound

/**
 * Calculates a power-of-two sample size for memory-friendly image previews.
 *
 * The original image is not modified; this value is used by BitmapFactory.Options.
 */
internal object ImagePreview {
    private const val TARGET_WIDTH = 1_200
    private const val TARGET_HEIGHT = 900

    fun calculateSampleSize(width: Int, height: Int): Int {
        if (width <= 0 || height <= 0) return 1

        var sampleSize = 1

        while (width / (sampleSize * 2) >= TARGET_WIDTH ||
            height / (sampleSize * 2) >= TARGET_HEIGHT
        ) {
            sampleSize *= 2
        }

        return sampleSize
    }
}
