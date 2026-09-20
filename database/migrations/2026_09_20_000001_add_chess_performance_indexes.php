<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SSE stream query: WHERE user_id = ? AND id > ? ORDER BY id
        Schema::table('chess_events', function (Blueprint $table) {
            $table->index(['user_id', 'id'], 'chess_events_user_cursor');
        });

        // sweepTimeouts: WHERE status = 'active' AND last_move_at < ?
        Schema::table('chess_games', function (Blueprint $table) {
            $table->index(['status', 'last_move_at'], 'chess_games_active_sweep');
        });

        // loadPosition: WHERE game_id = ? ORDER BY move_number, id
        Schema::table('chess_moves', function (Blueprint $table) {
            $table->index(['game_id', 'move_number', 'id'], 'chess_moves_game_replay');
        });
    }

    public function down(): void
    {
        Schema::table('chess_events', function (Blueprint $table) {
            $table->dropIndex('chess_events_user_cursor');
        });
        Schema::table('chess_games', function (Blueprint $table) {
            $table->dropIndex('chess_games_active_sweep');
        });
        Schema::table('chess_moves', function (Blueprint $table) {
            $table->dropIndex('chess_moves_game_replay');
        });
    }
};
