<?php

namespace App\Filament\Concerns;

use App\Support\RoleAccess;
use Illuminate\Database\Eloquent\Model;

/**
 * Survey content (questions, unsur, editions): administrators and the
 * Tim Survei manage it; other staff roles do not see these menus.
 */
trait SurveyManagersOnly
{
    public static function can(string $action, ?Model $record = null): bool
    {
        return (bool) auth()->user()?->hasAnyRole(RoleAccess::SURVEY_MANAGERS) && parent::can($action, $record);
    }
}
