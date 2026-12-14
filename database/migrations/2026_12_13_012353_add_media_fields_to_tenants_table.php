<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('tagline', 220)->nullable()->after('name');
            $table->string('cover_image_path')->nullable()->after('whatsapp_number');
            $table->json('gallery_images')->nullable()->after('cover_image_path');
            $table->string('promo_video_url')->nullable()->after('gallery_images');
            $table->string('promo_video_path')->nullable()->after('promo_video_url');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'tagline',
                'cover_image_path',
                'gallery_images',
                'promo_video_url',
                'promo_video_path',
            ]);
        });
    }
};