<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD = ['members.approve', 'members.manage', 'events.manage', 'announcements', 'limits.manage', 'planet.edit', 'roles.assign'];

    public function up(): void
    {
        // Un codice per Pianeta, per sconto e per mese (chapter_id NULL = codice generale di Kommunity)
        Schema::create('subscription_discount_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chapter_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('percent');
            $table->char('period', 7);                       // mese di validità, es. 2027-01
            $table->string('code', 40)->unique();
            $table->string('slot', 40)->nullable()->unique(); // un solo codice in uso per posto; NULL = sostituito
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('member_subscriptions', function (Blueprint $table): void {
            $table->string('billing', 10)->nullable();        // monthly | yearly
            $table->decimal('list_price', 8, 2)->nullable();
            $table->unsignedTinyInteger('discount_percent')->nullable();
            $table->decimal('amount_due', 8, 2)->nullable();
            $table->foreignId('discount_code_id')->nullable()->constrained('subscription_discount_codes')->nullOnDelete();
        });

        // Nuovo permesso "codici sconto": lo riceve chi aveva già tutti gli altri
        foreach (['planet_roles', 'chapter_leaders'] as $name) {
            foreach (DB::table($name)->whereNotNull('permissions')->get(['id', 'permissions']) as $row) {
                $permissions = (array) json_decode($row->permissions, true);
                if (array_diff(self::OLD, $permissions) === [] && ! in_array('discounts.manage', $permissions, true)) {
                    DB::table($name)->where('id', $row->id)->update(['permissions' => json_encode([...$permissions, 'discounts.manage'])]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('member_subscriptions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('discount_code_id');
            $table->dropColumn(['billing', 'list_price', 'discount_percent', 'amount_due']);
        });
        Schema::dropIfExists('subscription_discount_codes');
    }
};
