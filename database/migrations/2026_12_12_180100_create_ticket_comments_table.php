<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_comments', function (Blueprint $table) {
            $table->id();

            // Deleting a ticket removes its thread (the Ticket model also deletes the
            // comments one by one so their attachments are removed from storage).
            $table->foreignId('ticket_id')
                ->constrained('tickets')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->text('body');

            // Internal notes are written by staff for staff: customers never see them.
            $table->boolean('is_internal')->default(false);

            $table->timestamps();

            // The thread query: one ticket, optionally only public comments, in order.
            $table->index(['ticket_id', 'is_internal', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_comments');
    }
};
