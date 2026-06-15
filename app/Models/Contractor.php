<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contractor extends Model
{
    use HasUuids, SoftDeletes;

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
