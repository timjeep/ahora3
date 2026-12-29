<?php

namespace App\Models;

use App\Models\Concerns\HasBrandImages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasBrandImages, HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $fillable = [
        'old_customer_id',
        'name',
        'long_name',
        'slug',
        'email',
        'telephone',
        'country_code',
        'currency_id',
        'billing_address_id',
        'shipping_address_id',
        'logo',
        'favicon',
        'background_color',
        'logo_legacy_media_id',
        'units',
        'date_format',
        'time_format',
        'report_format_id',
    ];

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

    public function reportFormat()
    {
        return $this->belongsTo(ReportFormat::class);
    }

    public function sites()
    {
        return $this->belongsToMany(Site::class, 'client_site')->withPivot('owner');
    }

    public function contractors()
    {
        return $this->belongsToMany(Contractor::class, 'contractor_client')->withTimestamps();
    }

    public function fieldJobs(): Builder
    {
        $siteIds = $this->sites()->pluck('sites.id');

        return FieldJob::query()->where(function (Builder $query) use ($siteIds): void {
            $query->where('client_id', $this->id)
                ->orWhereIn('site_id', $siteIds);
        });
    }

    public function users()
    {
        return $this->morphToMany(User::class, 'roleable', 'role_user')
            ->using(RoleUser::class)
            ->withPivot('role_id');
    }

    public function getRoles()
    {
        return Role::where('slug', 'like', 'client-%')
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
