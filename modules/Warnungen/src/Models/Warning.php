<?php

namespace Modules\Warnungen\src\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Carbon;

/**
 * An official warning for the Wehr's area (NINA, DWD) or an ODL value over the threshold.
 *
 * @property int $id
 * @property string $source
 * @property string $external_id
 * @property ?string $provider
 * @property int $level
 * @property ?string $hidden_reason
 * @property string $title
 * @property ?string $description
 * @property ?string $instruction
 * @property ?string $area
 * @property ?Carbon $starts_at
 * @property ?Carbon $expires_at
 * @property ?Carbon $ended_at
 * @property ?int $notified_level
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Warning extends Model
{
    use Prunable;

    protected $table = 'wn_warnings';

    /** Ended warnings are kept this long for the list, then pruned */
    public const KEEP_DAYS = 90;

    public const SOURCES = ['nina' => 'NINA', 'dwd' => 'DWD', 'odl' => 'Radioaktivität (BfS)'];

    /** CAP severity → level */
    public const SEVERITIES = ['Minor' => 1, 'Moderate' => 2, 'Severe' => 3, 'Extreme' => 4];

    /** How the levels are called (NINA wording) */
    public const LEVELS = [1 => 'Hinweis', 2 => 'Warnung', 3 => 'Gefahr', 4 => 'Extreme Gefahr'];

    /** How the DWD calls them */
    public const DWD_LEVELS = [1 => 'Wetterwarnung', 2 => 'Markante Wetterwarnung', 3 => 'Unwetterwarnung', 4 => 'Extreme Unwetterwarnung'];

    /** Why a message is not shown to the Kameraden (the admin sees all of them) */
    public const HIDDEN_REASONS = [
        'level' => 'unter der gewählten Stufe',
        'advance' => 'Vorabinformation',
        'duplicate' => 'kommt schon direkt vom DWD',
    ];

    /** NINA's providers, readable */
    public const PROVIDERS = ['MOWAS' => 'MoWaS', 'KATWARN' => 'KATWARN', 'BIWAPP' => 'BIWAPP', 'DWD' => 'DWD', 'LHP' => 'Hochwasser', 'POLICE' => 'Polizei'];

    protected $fillable = ['source', 'external_id', 'provider', 'level', 'hidden_reason', 'title', 'description', 'instruction', 'area', 'starts_at', 'expires_at', 'ended_at'];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'notified_level' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** Still listed by the source and not expired */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('ended_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** What the Kameraden see: at or above the chosen levels, no advance information, nothing twice */
    public function scopeShown(Builder $query): void
    {
        $query->whereNull('hidden_reason');
    }

    public function isShown(): bool
    {
        return $this->hidden_reason === null;
    }

    public function hiddenLabel(): ?string
    {
        return $this->hidden_reason === null ? null : (self::HIDDEN_REASONS[$this->hidden_reason] ?? $this->hidden_reason);
    }

    public function isCurrent(): bool
    {
        return $this->ended_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function levelLabel(): string
    {
        if ($this->source === 'odl') {
            return 'Schwelle überschritten';
        }

        return ($this->source === 'dwd' || $this->provider === 'DWD' ? self::DWD_LEVELS : self::LEVELS)[$this->level] ?? 'Warnung';
    }

    /** "DWD", "MoWaS", "Radioaktivität (BfS)" */
    public function sourceLabel(): string
    {
        if ($this->source === 'nina' && $this->provider) {
            return self::PROVIDERS[$this->provider] ?? $this->provider;
        }

        return self::SOURCES[$this->source] ?? $this->source;
    }

    /** Tailwind classes for the level, from yellow to violet like the official maps */
    public function levelClasses(): string
    {
        return match (true) {
            $this->level >= 4 => 'bg-purple-700 text-white',
            $this->level === 3 => 'bg-red-600 text-white',
            $this->level === 2 => 'bg-orange-500 text-white',
            default => 'bg-yellow-300 text-gray-900',
        };
    }

    public function prunable(): Builder
    {
        return static::query()->where(fn ($q) => $q
            ->where('ended_at', '<', now()->subDays(self::KEEP_DAYS))
            ->orWhere(fn ($e) => $e->whereNull('ended_at')->where('expires_at', '<', now()->subDays(self::KEEP_DAYS))));
    }
}
