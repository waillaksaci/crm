<?php

namespace App\Enums;

enum ActivityType: string
{
    case Note = 'note';
    case Call = 'call';
    case Email = 'email';
    case Meeting = 'meeting';

    public function label(): string
    {
        return match ($this) {
            self::Note => 'Note',
            self::Call => 'Call',
            self::Email => 'Email',
            self::Meeting => 'Meeting',
        };
    }

    /**
     * Type is a category rather than a status, so the hues here are only
     * telling the four kinds apart — they carry none of the won/lost
     * meaning the status badges do.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Note => 'bg-badge-slate-tint text-badge-slate-text dark:bg-badge-dark-slate-tint dark:text-badge-dark-slate-text',
            self::Call => 'bg-badge-green-tint text-badge-green-text dark:bg-badge-dark-green-tint dark:text-badge-dark-green-text',
            self::Email => 'bg-badge-amber-tint text-badge-amber-text dark:bg-badge-dark-amber-tint dark:text-badge-dark-amber-text',
            self::Meeting => 'bg-badge-red-tint text-badge-red-text dark:bg-badge-dark-red-tint dark:text-badge-dark-red-text',
        };
    }

    /**
     * The "d" attribute of a 24x24 Heroicons outline glyph, so the timeline
     * can draw the icon inline without pulling in an icon package.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Note => 'M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zM18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10',
            self::Call => 'M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z',
            self::Email => 'M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75',
            self::Meeting => 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z',
        };
    }
}
