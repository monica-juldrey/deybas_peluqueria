<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'color'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Fallback palette for employees who have no explicit colour yet.
     *
     * Saturated mid-tones on purpose: the calendar paints the status as a pastel
     * fill and the employee colour as the border, so a washed-out palette would
     * disappear against the fill. Adjacent entries are far apart in hue so that
     * consecutively created employees never look alike.
     */
    private const COLOR_PALETTE = [
        '#2563EB', // blue
        '#DC2626', // red
        '#16A34A', // green
        '#D97706', // amber
        '#7C3AED', // violet
        '#0891B2', // cyan
        '#DB2777', // pink
        '#65A30D', // lime
        '#EA580C', // orange
        '#0D9488', // teal
    ];

    /**
     * Exposed to every Inertia page so the frontend never has to reimplement the
     * fallback (and never renders an employee without a colour).
     */
    protected $appends = ['display_color'];

    /**
     * The palette offered in the admin UI. Exposed so the colour picker renders
     * the same swatches the fallback draws from, instead of keeping a second
     * hardcoded copy in JavaScript that could silently drift.
     */
    public static function colorPalette(): array
    {
        return self::COLOR_PALETTE;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Route name to land on after any successful authentication step.
     *
     * There is no shared `dashboard` route in this application — it is split
     * per role (admin.dashboard / employee.dashboard). Every redirect-after-auth
     * path MUST resolve the name through here; hardcoding `route('dashboard')`
     * throws RouteNotFoundException and surfaces as a 500.
     */
    public function homeRoute(): string
    {
        return $this->isAdmin() ? 'admin.dashboard' : 'employee.dashboard';
    }

    /**
     * The colour to paint this employee with, always a usable hex value.
     *
     * Keyed by id rather than by list position so an employee keeps the same
     * colour forever — reindexing on creation order would reshuffle the whole
     * calendar every time someone is added or removed.
     */
    public function getDisplayColorAttribute(): string
    {
        return $this->color ?: $this->paletteColor();
    }

    /**
     * The automatic colour for this employee, ignoring any explicit choice.
     *
     * The edit screen needs this to label the "Automático" option with the
     * colour it would actually apply — `display_color` cannot answer that once
     * an explicit colour is set, because it returns the explicit one.
     */
    public function paletteColor(): string
    {
        return self::COLOR_PALETTE[(int) $this->id % count(self::COLOR_PALETTE)];
    }

    public function executedServices(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AttentionService::class, 'employee_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
