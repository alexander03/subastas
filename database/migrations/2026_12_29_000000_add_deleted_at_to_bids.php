<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Las pujas anuladas se conservan, marcadas con la fecha en que se dejaron sin efecto
class AddDeletedAtToBids extends Migration
{
    public function up()
    {
        Schema::table('bids', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down()
    {
        Schema::table('bids', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
}
