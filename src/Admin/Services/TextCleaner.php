<?php
namespace WCSAA\Admin\Services;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * TextCleaner
 *
 * Utility to normalize and sanitize AI text outputs for reviews.
 */
class TextCleaner {
    /**
     * Clean review text by removing quotes, length notes, and extra whitespace.
     *
     * @param string $text Raw text from AI.
     * @return string Cleaned text suitable for storing as review content.
     */
    public static function clean_review_text( $text ) {
        $t = trim( (string) $text );
        if ( $t === '' ) { return $t; }
        // Strip wrapping quotes if present (", ', «», “”, „) at both ends
        $t = preg_replace('/^[\x{00AB}\x{201C}\x{201D}\x{201E}\x{201A}"\']\s*(.*?)\s*[\x{00BB}\x{201C}\x{201D}\x{201E}\x{201A}"\']$/u', '$1', $t);
        // Remove trailing notes like (149 симв.), (150 символов), (149 chars), etc.
        $t = preg_replace('/\s*\((?:\d+\s*(?:симв|символ(?:ов)?|знаков|characters?|chars?)\.?|[^)]*симв[^)]*)\)\s*$/ui', '', $t);
        // Remove code fences or extra quotes around the entire text again after trimming
        $t = trim($t);
        $t = preg_replace('/^`{1,3}\s*(.*?)\s*`{1,3}$/s', '$1', $t);
        // Collapse excessive whitespace
        $t = preg_replace('/\s+/u', ' ', $t);
        // Final trim and strip any lingering wrapping quotes
        $t = trim($t, " \t\n\r\0\x0B\xE2\x80\x9C\xE2\x80\x9D\xE2\x80\x9E\xC2\xAB\xC2\xBB'\"");
        return $t;
    }
}
