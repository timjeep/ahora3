<?php

namespace App\Models\Concerns;

use App\Support\BrandAsset;

trait HasBrandImages
{
    public function logoUrl(): ?string
    {
        return app(BrandAsset::class)->url($this->getAttribute('logo'));
    }

    public function faviconUrl(): ?string
    {
        return app(BrandAsset::class)->url($this->getAttribute('favicon'));
    }
}
