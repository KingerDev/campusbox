<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Študentská appka: overenie študenta, prihlásenie bez hesla, platby, obľúbené, hodnotenia, hlásenia a push.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Overenie študenta (ISIC alebo univerzitný e‑mail), platí do konca semestra.
            $table->timestamp('student_verified_at')->nullable();
            $table->date('student_verified_until')->nullable();
            $table->string('student_method', 10)->nullable(); // isic | mail
            $table->string('university', 120)->nullable();
            $table->string('university_email')->nullable()->unique();
            $table->string('isic_number', 20)->nullable()->unique();
            // Prihlásenie cez Apple / Google.
            $table->string('apple_id')->nullable()->unique();
            $table->string('google_id')->nullable()->unique();
            // Nastavenia notifikácií z profilu.
            $table->boolean('notify_nearby')->default(true);
            $table->boolean('notify_favorites')->default(true);
            $table->boolean('notify_reminder')->default(true);
            $table->string('delivery_address')->nullable();
        });

        // Jednorazové kódy a odkazy: prihlásenie e‑mailom a overenie univerzitného e‑mailu.
        Schema::create('login_codes', function (Blueprint $table) {
            $table->id();
            $table->string('purpose', 10); // login | student
            $table->string('email');
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code_hash');
            $table->string('token_hash', 64)->unique();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            $table->index(['purpose', 'email']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('business_id')->constrained()->nullOnDelete();
            $table->decimal('delivery_fee', 6, 2)->default(0)->after('total');
            // Okno výdaja v čase objednávky (podnik ho môže neskôr zmeniť, objednávka si drží svoje).
            $table->string('pickup_from', 5)->nullable();
            $table->string('pickup_to', 5)->nullable();
            $table->string('payment_method', 10)->nullable(); // wallet | card
            $table->string('payment_intent_id')->nullable()->unique();
            $table->decimal('refunded_amount', 8, 2)->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->index(['user_id', 'status']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('regular_price', 8, 2)->nullable()->after('unit_price');
            // Vybrané voľby k jedlu: [{q, n, p}] – otázka, odpoveď, príplatok v centoch.
            $table->json('options')->nullable();
        });

        // Rozpracovaná platba: košík sa stane objednávkou až po úspešnej platbe.
        Schema::create('checkouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('pending'); // pending | completed | refunded
            $table->json('payload');
            $table->unsignedInteger('amount'); // v centoch
            $table->string('payment_method', 10);
            $table->string('payment_intent_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->boolean('notify')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'business_id']);
        });

        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('stars');
            $table->json('tags');
            $table->timestamps();
            $table->index('business_id');
        });

        Schema::create('order_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 20);
            $table->string('note', 500)->nullable();
            $table->boolean('refunded')->default(false);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('push_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token')->unique();
            $table->string('platform', 10)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_tokens');
        Schema::dropIfExists('order_reports');
        Schema::dropIfExists('ratings');
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('checkouts');

        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn(['regular_price', 'options']));

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status']);
            $table->dropUnique(['payment_intent_id']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['delivery_fee', 'pickup_from', 'pickup_to', 'payment_method', 'payment_intent_id', 'refunded_amount', 'refunded_at', 'reminded_at']);
        });

        Schema::dropIfExists('login_codes');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['university_email']);
            $table->dropUnique(['isic_number']);
            $table->dropUnique(['apple_id']);
            $table->dropUnique(['google_id']);
            $table->dropColumn(['student_verified_at', 'student_verified_until', 'student_method', 'university', 'university_email', 'isic_number', 'apple_id', 'google_id', 'notify_nearby', 'notify_favorites', 'notify_reminder', 'delivery_address']);
        });
    }
};
