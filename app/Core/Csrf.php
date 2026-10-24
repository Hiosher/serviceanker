<?php

declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    /**
     * Gibt das aktuelle CSRF-Token aus der Benutzersitzung zurück.
     */
    public static function token(): string
    {
        return Session::getCsrfToken();
    }

    /**
     * Erzeugt ein fertiges, XSS-sicher maskiertes HTML-Hidden-Input-Feld für Formulare.
     */
    public static function tokenField(): string
    {
        $token = self::token();
        $escaped = htmlspecialchars($token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<input type="hidden" name="_csrf_token" value="' . $escaped . '">';
    }

    /**
     * Alias für tokenField() zur bequemen Einbindung in Formularen.
     */
    public static function fields(): string
    {
        return self::tokenField();
    }

    /**
     * Validiert ein übergebenes Token gegen das in der Session gespeicherte Token.
     */
    public static function validate(?string $submittedToken): bool
    {
        $sessionToken = self::token();
        if ($sessionToken === '' || $submittedToken === null || $submittedToken === '') {
            return false;
        }

        return hash_equals($sessionToken, $submittedToken);
    }
}
