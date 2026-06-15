<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->string('name', 5);
            $table->char('symbol', 1);
            $table->timestamps();
        });

        Schema::create('addresses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->string('street1')->nullable();
            $table->string('street2')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->timestamps();

            $table->foreign('country_code')->references('code')->on('countries')->nullOnDelete();
        });

        Schema::create('contractor_client', function (Blueprint $table) {
            $table->foreignUuid('contractor_id')->constrained('contractors')->cascadeOnDelete();
            $table->foreignUuid('client_id')->constrained('clients')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['contractor_id', 'client_id']);
        });

        Schema::table('contractors', function (Blueprint $table) {
            $table->boolean('active')->default(true)->after('name');
            $table->string('url')->nullable()->after('active');
            $table->string('domain')->nullable()->after('url');
            $table->string('domain2')->nullable()->after('domain');
            $table->string('slug')->nullable()->after('domain2');
            $table->string('s3')->nullable()->after('slug');
            $table->string('favicon')->nullable()->after('logo');
            $table->string('email')->nullable()->after('favicon');
            $table->string('telephone')->nullable()->after('email');
            $table->char('country_code', 2)->nullable()->after('telephone');
            $table->foreignUuid('currency_id')->nullable()->after('country_code')->constrained('currencies')->nullOnDelete();
            $table->foreignUuid('billing_address_id')->nullable()->after('currency_id')->constrained('addresses')->nullOnDelete();
            $table->foreignUuid('shipping_address_id')->nullable()->after('billing_address_id')->constrained('addresses')->nullOnDelete();
            $table->string('business_number')->nullable()->after('shipping_address_id');
            $table->string('tax_number')->nullable()->after('business_number');
            $table->unsignedInteger('certification_id')->nullable()->after('tax_number');
            $table->string('google_apikey')->nullable()->after('certification_id');
            $table->string('google_analytics')->nullable()->after('google_apikey');
            $table->string('mail_host')->nullable()->after('google_analytics');
            $table->string('mail_username')->nullable()->after('mail_host');
            $table->string('mail_password')->nullable()->after('mail_username');
            $table->string('mail_address')->nullable()->after('mail_password');
            $table->string('mail_name')->nullable()->after('mail_address');
            $table->string('admin_email')->nullable()->after('mail_name');
            $table->string('accounts_email')->nullable()->after('admin_email');
            $table->string('background_color', 24)->nullable()->after('accounts_email');
            $table->unsignedBigInteger('logo_legacy_media_id')->nullable()->after('background_color');
            $table->unsignedBigInteger('favicon_legacy_media_id')->nullable()->after('logo_legacy_media_id');
            $table->unsignedBigInteger('letterhead_top_legacy_media_id')->nullable()->after('favicon_legacy_media_id');
            $table->unsignedBigInteger('letterhead_bottom_legacy_media_id')->nullable()->after('letterhead_top_legacy_media_id');

            $table->foreign('country_code')->references('code')->on('countries')->nullOnDelete();
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->string('long_name')->nullable()->after('name');
            $table->string('slug')->nullable()->after('long_name');
            $table->string('email')->nullable()->after('slug');
            $table->string('telephone')->nullable()->after('email');
            $table->char('country_code', 2)->nullable()->after('telephone');
            $table->foreignUuid('currency_id')->nullable()->after('country_code')->constrained('currencies')->nullOnDelete();
            $table->foreignUuid('billing_address_id')->nullable()->after('currency_id')->constrained('addresses')->nullOnDelete();
            $table->foreignUuid('shipping_address_id')->nullable()->after('billing_address_id')->constrained('addresses')->nullOnDelete();
            $table->unsignedInteger('logo_legacy_media_id')->nullable()->after('shipping_address_id');

            $table->foreign('country_code')->references('code')->on('countries')->nullOnDelete();
        });

    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['country_code']);
            $table->dropForeign(['currency_id']);
            $table->dropForeign(['billing_address_id']);
            $table->dropForeign(['shipping_address_id']);
            $table->dropColumn([
                'long_name', 'slug', 'email', 'telephone', 'country_code', 'currency_id',
                'billing_address_id', 'shipping_address_id', 'logo_legacy_media_id',
            ]);
        });

        Schema::table('contractors', function (Blueprint $table) {
            $table->dropForeign(['country_code']);
            $table->dropForeign(['currency_id']);
            $table->dropForeign(['billing_address_id']);
            $table->dropForeign(['shipping_address_id']);
            $table->dropColumn([
                'active', 'url', 'domain', 'domain2', 'slug', 's3', 'favicon', 'email', 'telephone',
                'country_code', 'currency_id', 'billing_address_id', 'shipping_address_id',
                'business_number', 'tax_number', 'certification_id', 'google_apikey', 'google_analytics',
                'mail_host', 'mail_username', 'mail_password', 'mail_address', 'mail_name',
                'admin_email', 'accounts_email', 'background_color',
                'logo_legacy_media_id', 'favicon_legacy_media_id',
                'letterhead_top_legacy_media_id', 'letterhead_bottom_legacy_media_id',
            ]);
        });

        Schema::dropIfExists('contractor_client');
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('currencies');
    }
};
