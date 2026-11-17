<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * citation_data: title, authors, year, institution, degree and adviser exactly as printed in the PDF,
     * each with the page it came from. pub_year: the printed year, used by the search year filter.
     */
    public function up(): void
    {
        Schema::table('records', function (Blueprint $table) {
            $table->json('citation_data')->nullable()->after('index_status');
            $table->unsignedSmallInteger('pub_year')->nullable()->after('citation_data');
        });
    }

    public function down(): void
    {
        Schema::table('records', function (Blueprint $table) {
            $table->dropColumn(['citation_data', 'pub_year']);
        });
    }
};
