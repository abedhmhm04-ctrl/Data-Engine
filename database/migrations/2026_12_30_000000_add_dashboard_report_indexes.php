<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->index(
                ['user_id', 'created_at', 'id'],
                'reports_user_created_id_idx'
            );
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->index(
                ['user_id', 'created_at'],
                'documents_user_created_idx'
            );
            $table->index(
                ['user_id', 'status', 'created_at'],
                'documents_user_status_created_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex('documents_user_status_created_idx');
            $table->dropIndex('documents_user_created_idx');
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->dropIndex('reports_user_created_id_idx');
        });
    }
};
