<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('description', 255)->nullable();
            $table->decimal('nightly_rate', 12, 2)->default(0);
            $table->unsignedSmallInteger('capacity')->default(2);
            $table->timestamps();
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('room_type_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('floor')->nullable();
            $table->string('state', 24)->default('libre');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['state', 'is_active']);
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 100);
            $table->string('last_name', 100)->index();
            $table->string('phone', 30)->nullable()->index();
            $table->string('email', 150)->nullable()->index();
            $table->string('nationality', 60)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('id_document_type', 40)->nullable();
            $table->string('id_document_number', 80)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['last_name', 'first_name']);
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 24)->unique();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('channel', 24);
            $table->date('arrival_date');
            $table->time('arrival_time')->nullable();
            $table->date('departure_date');
            $table->string('status', 24)->default('attendue');
            $table->decimal('nightly_rate', 12, 2);
            $table->decimal('early_checkin_fee', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2);
            $table->string('currency', 3)->default('XOF');
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['room_id', 'arrival_date', 'departure_date']);
            $table->index(['status', 'arrival_date', 'departure_date']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->decimal('exchange_rate', 10, 4)->default(1);
            $table->decimal('amount_xof', 12, 2);
            $table->string('method', 24);
            $table->boolean('is_deposit')->default(false);
            $table->timestamp('paid_at');
            $table->string('reference', 100)->nullable();
            $table->timestamps();
            $table->index(['reservation_id', 'paid_at']);
        });

        Schema::create('hotel_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('type', 24);
            $table->string('number', 32)->unique();
            $table->date('issued_on');
            $table->timestamps();
            $table->index(['reservation_id', 'type']);
        });

        Schema::create('housekeeping_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->date('task_date')->index();
            $table->string('priority', 16)->default('normale');
            $table->string('status', 16)->default('a_faire');
            $table->time('scheduled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['task_date', 'status', 'priority']);
        });

        Schema::create('transmission_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('content');
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('hotel_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->string('value', 255);
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 60);
            $table->string('entity', 60);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['entity', 'entity_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('hotel_settings');
        Schema::dropIfExists('transmission_notes');
        Schema::dropIfExists('housekeeping_tasks');
        Schema::dropIfExists('hotel_documents');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('room_types');
    }
};
