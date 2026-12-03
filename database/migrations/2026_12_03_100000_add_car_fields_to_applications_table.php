<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Autos im Haushalt" on the application form. Nullable: applications from
 * before the question was added (and legacy imports) have no answer; the
 * public form requires it from now on.
 */
return new class extends Migration
{
	public function up(): void
	{
		Schema::table('applications', function (Blueprint $table) {
			$table->boolean('has_car')->nullable()->after('pets_description');
			$table->unsignedTinyInteger('car_count')->nullable()->after('has_car');
			$table->boolean('needs_parking')->nullable()->after('car_count');
		});
	}

	public function down(): void
	{
		Schema::table('applications', function (Blueprint $table) {
			$table->dropColumn(['has_car', 'car_count', 'needs_parking']);
		});
	}
};
