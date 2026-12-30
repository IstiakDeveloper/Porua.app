<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsSetting extends Model
{
    /** Bangla costs one SMS per 70 characters, so these stay short. */
    public const TEMPLATES = [
        'absent' => '{name} আজ স্কুলে অনুপস্থিত। {school}',
        'late' => '{name} আজ {time} এ দেরিতে এসেছে। {school}',
        'in' => '{name} {time} এ স্কুলে এসেছে। {school}',
        'out' => '{name} {time} এ স্কুল থেকে বের হয়েছে। {school}',
        'fee' => '{name} এর {amount} টাকা ফি বকেয়া। {school}',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'params' => 'array',
            'headers' => 'array',
            'templates' => 'array',
            'api_key' => 'encrypted',
            'daily_limit' => 'integer',
            'on_absent' => 'boolean',
            'on_late' => 'boolean',
            'on_in' => 'boolean',
            'on_out' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::query()->create([])->refresh();
    }

    public function isReady(): bool
    {
        return $this->enabled && filled($this->gateway_url);
    }

    public function template(string $type): string
    {
        return ($this->templates[$type] ?? null) ?: self::TEMPLATES[$type];
    }

    public function schoolLabel(): string
    {
        return $this->school_label ?: (string) (Setting::get('school_name') ?: config('app.name'));
    }

    /** @return list<string> */
    public function alertNumbers(): array
    {
        return collect(explode(',', (string) $this->alert_phones))
            ->map(fn ($phone) => \App\Support\BdPhone::normalize($phone))->filter()->unique()->values()->all();
    }
}
