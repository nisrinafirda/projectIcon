<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropUnique('unique_category_doc_number');
            $table->unique(['category', 'document_number', 'customer_name'], 'unique_category_doc_customer');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropUnique('unique_category_doc_customer');
            $table->unique(['category', 'document_number'], 'unique_category_doc_number');
        });
    }
};
