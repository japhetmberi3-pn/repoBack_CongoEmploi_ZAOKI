<?php

namespace App\Support;

/**
 * Nettoyage des textes saisis par les utilisateurs, contre le XSS stocké.
 * Aucun paquet externe : liste blanche de balises, tous les attributs supprimés
 * (donc ni on*=, ni style, ni href javascript:).
 */
class HtmlSanitizer
{
    /** Mise en forme autorisée dans les descriptions riches. */
    public const ALLOWED_TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'h3', 'h4', 'blockquote'];

    /** Texte brut : aucune balise. Les « < » isolés (ex. « salaire < 200 000 ») sont conservés. */
    public static function plain(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = self::dropDangerousBlocks($value);
        // Ne retire que ce qui ressemble à une balise : « < » suivi d'une lettre, de / ou de !
        $value = preg_replace('#<(?=[a-zA-Z/!?])[^>]*>?#u', '', $value);

        // Pas de html_entity_decode : « &lt;script&gt; » redeviendrait une vraie balise
        return trim($value);
    }

    /** HTML limité à la liste blanche, sans aucun attribut. */
    public static function html(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = self::dropDangerousBlocks($value);
        $value = strip_tags($value, self::ALLOWED_TAGS);
        // Supprime tous les attributs des balises autorisées restantes
        $value = preg_replace('#<(/?)([a-zA-Z0-9]+)\b[^>]*?(/?)>#', '<$1$2$3>', $value);

        return trim($value);
    }

    /** Retire les blocs dont le contenu même est dangereux (script, style, iframe…). */
    private static function dropDangerousBlocks(string $value): string
    {
        return preg_replace('#<(script|style|iframe|object|embed|svg|math|template)\b[^>]*>.*?</\1\s*>#is', '', $value);
    }
}
