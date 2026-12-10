<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Translator;
use DateTimeImmutable;

final readonly class Permission
{
    public function __construct(
        public int $id,
        public string $slug,
        public string $module,
        public string $description,
        public DateTimeImmutable $createdAt,
        public bool $requiresDualControl = false,
    ) {}

    /**
     * Liefert die lokalisierte Kurzbeschreibung dieser Berechtigung (F-074)
     * mit Fallback auf die in der Datenbank gespeicherte Beschreibung.
     */
    public function localizedDescription(?string $locale = null): string
    {
        return self::translateDescription($this->slug, $this->description, $locale);
    }

    /**
     * Löst die lokalisierte Beschreibung eines Berechtigungs-Slugs über `roles_permissions.permissions.*` auf.
     * Punkte im technischen Slug werden dabei als `__` kodiert, da der Translator Punkt-Pfade auflöst.
     */
    public static function translateDescription(?string $slug, ?string $fallback = null, ?string $locale = null): string
    {
        if ($slug !== null && $slug !== '') {
            $key = 'roles_permissions.permissions.' . self::slugToTranslationKey($slug);
            if (Translator::has($key, $locale)) {
                return Translator::trans($key, [], $locale);
            }
        }

        return (string) ($fallback ?? '');
    }

    public static function slugToTranslationKey(string $slug): string
    {
        return str_replace('.', '__', trim($slug));
    }
}
