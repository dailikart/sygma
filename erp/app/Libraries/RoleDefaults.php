<?php

namespace App\Libraries;

/**
 * Saved role → permission matrices (Roles & Permissions page) are a copy taken when
 * they were saved, so a module added later (e.g. Payroll) would stay hidden for every
 * role. syncNew() gives each role the default rights of modules that were not there
 * when the matrix was saved; modules the admin has already seen are left alone.
 */
class RoleDefaults
{
    /** Modules added after role matrices could be saved, without their own migration grant. */
    private const ADDED_LATER = ['payroll'];

    public static function module(string $permission): string
    {
        return strstr($permission, '.', true) ?: $permission;
    }

    /** Modules of all permissions that exist now. */
    public static function modules(): array
    {
        return array_values(array_unique(array_map([self::class, 'module'], array_keys((new \Config\AuthGroups())->permissions))));
    }

    /** Remember which modules existed when the matrix was saved. */
    public static function markKnown(): void
    {
        setting('AuthGroups.knownModules', self::modules());
    }

    /** @return list<string> modules newly granted */
    public static function syncNew(): array
    {
        $saved = setting()->get('AuthGroups.matrix');
        if (! is_array($saved)) {
            return []; // defaults in use: new modules apply already
        }
        $known = setting()->get('AuthGroups.knownModules');
        if (! is_array($known)) { // matrix saved before this was tracked: only modules known to be added since are new
            $known = array_diff(self::modules(), self::ADDED_LATER);
        }
        $known    = array_unique($known);
        $defaults = (new \Config\AuthGroups())->matrix;
        $added    = [];
        foreach ($defaults as $group => $perms) {
            if (! isset($saved[$group])) {
                continue;
            }
            foreach ($perms as $p) {
                $m = self::module($p);
                if (! in_array($m, $known, true) && ! in_array($p, $saved[$group], true)) {
                    $saved[$group][] = $p;
                    $added[$m]       = true;
                }
            }
        }
        setting('AuthGroups.matrix', $saved);
        self::markKnown();

        return array_keys($added);
    }
}
