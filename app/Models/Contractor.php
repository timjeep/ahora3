<?php

namespace App\Models;

use App\Models\Concerns\HasBrandImages;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contractor extends Model
{
    use HasBrandImages, HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $fillable = [
        'old_company_id',
        'name',
        'active',
        'url',
        'domain',
        'domain2',
        'slug',
        's3',
        'logo',
        'favicon',
        'email',
        'telephone',
        'country_code',
        'currency_id',
        'billing_address_id',
        'shipping_address_id',
        'business_number',
        'tax_number',
        'certification_id',
        'google_apikey',
        'google_analytics',
        'mail_host',
        'mail_username',
        'mail_password',
        'mail_address',
        'mail_name',
        'admin_email',
        'accounts_email',
        'background_color',
        'logo_legacy_media_id',
        'favicon_legacy_media_id',
        'letterhead_top_legacy_media_id',
        'letterhead_bottom_legacy_media_id',
        'units',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    public function billingAddress()
    {
        return $this->belongsTo(Address::class, 'billing_address_id');
    }

    public function shippingAddress()
    {
        return $this->belongsTo(Address::class, 'shipping_address_id');
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function country()
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }

    public function sites()
    {
        return $this->hasMany(Site::class);
    }

    public function vehicles()
    {
        return $this->hasMany(Vehicle::class);
    }

    public function clients()
    {
        return $this->belongsToMany(Client::class, 'contractor_client')->withTimestamps();
    }

    public function forms(): HasMany
    {
        return $this->hasMany(Form::class);
    }

    public function taskTemplates(): HasMany
    {
        return $this->hasMany(TaskTemplate::class);
    }

    public function reportFormats(): HasMany
    {
        return $this->hasMany(ReportFormat::class);
    }

    public function fieldJobs(): HasMany
    {
        return $this->hasMany(FieldJob::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return list<string>
     */
    public static function hostNames(string $host): array
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            return [];
        }

        $bare = str_starts_with($host, 'www.') ? substr($host, 4) : $host;

        return array_values(array_unique([$bare, 'www.'.$bare]));
    }

    public static function findByHost(string $host): ?self
    {
        $names = self::hostNames($host);
        if ($names === []) {
            return null;
        }

        return self::query()
            ->where('active', true)
            ->where(function ($query) use ($names): void {
                $query->whereIn('domain', $names)
                    ->orWhereIn('domain2', $names);
            })
            ->first();
    }

    /**
     * @return array{name: string, logo: ?string, favicon: ?string, background_color: ?string}
     */
    public function brandPayload(): array
    {
        $color = $this->background_color;
        if (! is_string($color) || ! preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color)) {
            $color = null;
        }

        return [
            'name' => $this->name,
            'logo' => $this->logoUrl(),
            'favicon' => $this->faviconUrl(),
            'background_color' => $color,
        ];
    }

    public function users()
    {
        return $this->morphToMany(User::class, 'roleable', 'role_user')
            ->using(RoleUser::class)
            ->withPivot('role_id');
    }

    public function getRoles()
    {
        return Role::where('slug', 'like', 'contractor-%')
            ->get()
            ->mapWithKeys(function ($role) {
                return [$role->id => $role->name];
            })
            ->toArray();
    }

    public function hasRole(string $role)
    {
        $roles = $this->getRoles();

        return isset($roles[$role]);
    }
}
