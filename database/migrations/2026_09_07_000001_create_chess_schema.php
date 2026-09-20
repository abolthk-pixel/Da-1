<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chess platform schema — the first game inside the modular Games Hub.
 *
 * Everything chess-related lives in its own set of tables so future games
 * can be added beside it without touching this schema. The server is fully
 * authoritative: FEN positions, SAN move lists, clocks and results are all
 * persisted here and only ever computed by the PHP engine.
 */
return new class extends Migration
{
    public function up(): void
    {
        /* ---------------- per-game settings (Games Hub registry) ---------------- */
        Schema::create('chess_settings', function (Blueprint $table) {
            $table->id();
            $table->string('game_key', 50)->unique();
            $table->string('name', 100);
            $table->string('icon', 50)->default('chess');
            $table->string('route', 100)->default('/games/chess');
            $table->string('category', 50)->default('board');
            $table->boolean('enabled')->default(true);
            $table->boolean('ranked_enabled')->default(true);
            $table->json('config')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        /* ---------------- per-user chess statistics / ratings ---------------- */
        Schema::create('chess_statistics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->integer('rating')->default(1200);
            $table->integer('highest_rating')->default(1200);
            $table->unsignedInteger('games_played')->default(0);
            $table->unsignedInteger('wins')->default(0);
            $table->unsignedInteger('losses')->default(0);
            $table->unsignedInteger('draws')->default(0);
            $table->unsignedInteger('win_streak')->default(0);
            $table->unsignedInteger('best_streak')->default(0);
            $table->unsignedInteger('games_vs_ai')->default(0);
            $table->unsignedInteger('games_vs_players')->default(0);
            $table->unsignedInteger('ai_wins')->default(0);
            $table->unsignedInteger('checkmates')->default(0);
            $table->unsignedInteger('rated_games')->default(0);
            $table->timestamp('last_game_at')->nullable();
            $table->timestamps();
        });

        /* ---------------- games ---------------- */
        Schema::create('chess_games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('white_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('black_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('white_type', 10)->default('user'); // user | ai
            $table->string('black_type', 10)->default('user'); // user | ai
            $table->unsignedTinyInteger('ai_difficulty')->nullable(); // 1..5
            $table->string('mode', 10)->default('casual'); // casual | ranked
            $table->unsignedInteger('base_seconds')->default(600);
            $table->unsignedInteger('increment_seconds')->default(0);
            $table->string('time_control', 20)->default('10+0');
            $table->string('initial_fen', 120)->default('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1');
            $table->string('current_fen', 120);
            $table->string('turn', 1)->default('w');
            $table->unsignedSmallInteger('move_number')->default(1);
            $table->unsignedSmallInteger('moves_count')->default(0);
            $table->unsignedSmallInteger('halfmove_clock')->default(0);
            $table->string('status', 12)->default('active'); // waiting|active|paused|finished|aborted
            $table->string('result', 10)->nullable(); // white | black | draw
            $table->string('result_reason', 30)->nullable();
            $table->unsignedBigInteger('white_time_ms')->default(600000);
            $table->unsignedBigInteger('black_time_ms')->default(600000);
            $table->timestamp('last_move_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('winner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('rating_before')->nullable(); // {white: int, black: int}
            $table->json('rating_after')->nullable();
            $table->integer('white_rating_delta')->nullable();
            $table->integer('black_rating_delta')->nullable();
            $table->foreignId('draw_offered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('rematch_of_id')->nullable()->constrained('chess_games')->nullOnDelete();
            $table->foreignId('rematch_id')->nullable()->constrained('chess_games')->nullOnDelete();
            $table->text('pgn')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('created_at');
            $table->index(['white_user_id', 'status']);
            $table->index(['black_user_id', 'status']);
            $table->index('winner_user_id');
        });

        /* ---------------- moves ---------------- */
        Schema::create('chess_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('chess_games')->cascadeOnDelete();
            $table->unsignedSmallInteger('move_number');
            $table->string('color', 1);
            $table->string('from_square', 2);
            $table->string('to_square', 2);
            $table->string('piece', 1);
            $table->string('captured', 1)->nullable();
            $table->string('promotion', 1)->nullable();
            $table->string('san', 12);
            $table->string('fen_after', 120);
            $table->unsignedBigInteger('white_clock_ms')->nullable();
            $table->unsignedBigInteger('black_clock_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['game_id', 'move_number']);
            $table->index(['game_id', 'id']);
        });

        /* ---------------- invitations ---------------- */
        Schema::create('chess_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('receiver_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('game_id')->nullable()->constrained('chess_games')->nullOnDelete();
            $table->string('mode', 10)->default('casual');
            $table->unsignedInteger('base_seconds')->default(600);
            $table->unsignedInteger('increment_seconds')->default(0);
            $table->string('time_control', 20)->default('10+0');
            $table->string('message', 500)->nullable();
            $table->string('status', 12)->default('pending'); // pending|accepted|rejected|cancelled|expired
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['receiver_id', 'status']);
            $table->index(['sender_id', 'status']);
        });

        /* ---------------- rating history ---------------- */
        Schema::create('chess_rating_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('game_id')->constrained('chess_games')->cascadeOnDelete();
            $table->integer('rating_before');
            $table->integer('rating_after');
            $table->integer('delta');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });

        /* ---------------- achievements catalog + unlocks ---------------- */
        Schema::create('chess_achievements', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('title', 100);
            $table->string('description', 255);
            $table->string('icon', 50)->default('award');
            $table->string('condition_type', 40);
            $table->integer('condition_value')->default(1);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('chess_player_achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('achievement_id')->constrained('chess_achievements')->cascadeOnDelete();
            $table->foreignId('game_id')->nullable()->constrained('chess_games')->nullOnDelete();
            $table->timestamp('unlocked_at')->useCurrent();
            $table->timestamps();

            $table->unique(['user_id', 'achievement_id']);
        });

        /* ---------------- reports / abuse ---------------- */
        Schema::create('chess_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->nullable()->constrained('chess_games')->nullOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reported_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 40); // cheating|abuse|offensive|technical
            $table->string('details', 1000)->nullable();
            $table->string('status', 12)->default('open'); // open|reviewed|resolved|dismissed
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('reported_user_id');
        });

        /* ---------------- realtime outbox (durable, replayable) ---------------- */
        Schema::create('chess_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('game_id')->nullable();
            $table->string('type', 50);
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'id']);
        });

        /* ---------------- notifications: add 'chess' type ---------------- */
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            // Laravel 11+ natively rebuilds the table for column changes.
            Schema::table('notifications', function (Blueprint $table) {
                $table->enum('type', [
                    'grade_posted', 'assignment_due', 'attendance_alert',
                    'message', 'announcement', 'chess',
                ])->default('message')->change();
            });
        } else {
            DB::statement("ALTER TABLE notifications MODIFY type ENUM('grade_posted','assignment_due','attendance_alert','message','announcement','chess') NOT NULL DEFAULT 'message'");
        }

        /* ---------------- catalog seed (system config, not mock data) ---------------- */
        $this->seedCatalog();
    }

    protected function seedCatalog(): void
    {
        $now = now();

        DB::table('chess_settings')->insertOrIgnore([
            'game_key' => 'chess',
            'name' => 'شطرنج',
            'icon' => 'chess',
            'route' => '/games/chess',
            'category' => 'board',
            'enabled' => true,
            'ranked_enabled' => true,
            'config' => json_encode([
                'difficulties' => [1, 2, 3, 4, 5],
                'timeControls' => ['1+0', '3+0', '3+2', '5+0', '5+3', '10+0', '10+5', '15+10', '30+0'],
            ]),
            'sort' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $achievements = [
            ['first_game', 'اولین بازی', 'اولین بازی شطرنج خود را انجام دادید', 'chess', 'games_played', 1, 1],
            ['first_win', 'اولین برد', 'اولین برد خود را به دست آوردید', 'trophy', 'wins', 1, 2],
            ['five_wins', '۵ برد', '۵ بازی را بردید', 'trophy', 'wins', 5, 3],
            ['ten_wins', '۱۰ برد', '۱۰ بازی را بردید', 'trophy', 'wins', 10, 4],
            ['fifty_games', '۵۰ بازی', '۵۰ بازی انجام دادید', 'gamepad', 'games_played', 50, 5],
            ['win_streak_3', '۳ برد متوالی', '۳ بازی پشت سر هم بردید', 'flame', 'win_streak', 3, 6],
            ['win_streak_5', '۵ برد متوالی', '۵ بازی پشت سر هم بردید', 'flame', 'win_streak', 5, 7],
            ['first_checkmate', 'اولین مات', 'اولین بار حریف را مات کردید', 'crosshair', 'checkmates', 1, 8],
            ['checkmate_artist', 'هنرمند مات', '۱۰ بار حریف را مات کردید', 'crosshair', 'checkmates', 10, 9],
            ['beat_strong', 'پیروزی بر قویتر', 'حریفی با ریتینگ بالاتر را شکست دادید', 'sword', 'beat_strong', 1, 10],
            ['computer_basher', 'شکست کامپیوتر', '۱۰ برد مقابل کامپیوتر', 'cpu', 'ai_wins', 10, 11],
            ['rated_player', 'بازیکن ریتینگدار', '۱۰ بازی رتبهبندیشده انجام دادید', 'chart', 'rated_games', 10, 12],
            ['master', 'استاد شطرنج', 'به ریتینگ ۱۶۰۰ رسیدید', 'crown', 'rating', 1600, 13],
            ['undefeated_5', '۵ بازی بدون باخت', '۵ بازی پیاپی بدون باخت', 'shield', 'no_loss_streak', 5, 14],
        ];

        foreach ($achievements as [$key, $title, $desc, $icon, $cond, $value, $sort]) {
            DB::table('chess_achievements')->insertOrIgnore([
                'key' => $key,
                'title' => $title,
                'description' => $desc,
                'icon' => $icon,
                'condition_type' => $cond,
                'condition_value' => $value,
                'sort' => $sort,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chess_events');
        Schema::dropIfExists('chess_reports');
        Schema::dropIfExists('chess_player_achievements');
        Schema::dropIfExists('chess_achievements');
        Schema::dropIfExists('chess_rating_history');
        Schema::dropIfExists('chess_invitations');
        Schema::dropIfExists('chess_moves');
        Schema::dropIfExists('chess_games');
        Schema::dropIfExists('chess_statistics');
        Schema::dropIfExists('chess_settings');
    }
};