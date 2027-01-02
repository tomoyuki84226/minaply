<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('link_cards', function (Blueprint $table) {
            $table->id();
            $table->char('url_hash', 64)->unique();
            $table->string('domain', 253)->index();
            $table->string('path', 2048);
            $table->text('title')->nullable();
            $table->text('description')->nullable();
            $table->string('image_url', 2048)->nullable();
            $table->string('image_path', 2048)->nullable();
            $table->timestamps();

            $table->index('image_url', null, 'hash');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pgroonga');
            DB::statement('CREATE INDEX link_cards_domain_fulltext ON link_cards USING pgroonga (lower(domain) pgroonga_text_full_text_search_ops_v2)');
            DB::statement('CREATE INDEX link_cards_title_fulltext ON link_cards USING pgroonga (title)');
        }

        Schema::create('link_card_sources', function (Blueprint $table) {
            $table->char('id', 64)->primary();
            $table->foreignId('link_card_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('link_card_ratings', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('link_card_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('rating');
            $table->timestamps();

            $table->primary(['user_id', 'link_card_id']);
        });

        Schema::create('post_request_contexts', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_id');
            $table->ipAddress('ip_address')->nullable();
            $table->char('browser_id_hash', 64);
            $table->text('user_agent')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index('request_id');
            $table->index('browser_id_hash');
            $table->index('created_at');
        });

        Schema::create('plys', function (Blueprint $table) {
            $table->id();
            $table->string('ply_id', 22)->unique();
            $table->bigInteger('comments_count')->default(0);
            $table->bigInteger('good_reactions_count')->default(0);
            $table->bigInteger('bad_reactions_count')->default(0);
            $table->foreignId('link_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_request_context_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
            $table->foreignId('deleted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('deletion_reason', 32)->nullable();
            $table->softDeletes();

            $table->index(['link_card_id', 'deleted_at', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX plys_body_fulltext ON plys USING pgroonga (body)');
        }

        Schema::create('ply_attachments', function (Blueprint $table) {
            $table->id();
            $table->char('attachment_id', 22)->unique();
            $table->foreignId('ply_id')->constrained('plys')->cascadeOnDelete();
            $table->enum('media_type', ['image', 'video']);
            $table->string('path', 2048);
            $table->string('thumbnail_path', 2048)->nullable();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('thumbnail_size')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->enum('status', ['pending', 'processing', 'ready', 'failed'])->default('pending');
            $table->timestamp('created_at')->useCurrent();
            $table->string('archive_disk', 32)->nullable();
            $table->string('archive_path', 2048)->nullable();
            $table->softDeletes();
        });

        Schema::create('ply_comments', function (Blueprint $table) {
            $table->id();
            $table->string('comment_id', 22)->unique();
            $table->bigInteger('good_reactions_count')->default(0);
            $table->bigInteger('bad_reactions_count')->default(0);
            $table->foreignId('ply_id')->constrained('plys')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_request_context_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
            $table->foreignId('deleted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('deletion_reason', 32)->nullable();
            $table->softDeletes();

            $table->index(['ply_id', 'deleted_at', 'created_at']);
        });

        Schema::create('content_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ply_id')->nullable()->constrained('plys')->cascadeOnDelete();
            $table->foreignId('ply_comment_id')->nullable()->constrained('ply_comments')->cascadeOnDelete();
            $table->enum('reaction', ['good', 'bad']);
            $table->timestamps();

            $table->unique(['user_id', 'ply_id']);
            $table->unique(['user_id', 'ply_comment_id']);
            $table->index(['ply_id', 'reaction']);
            $table->index(['ply_comment_id', 'reaction']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE content_reactions ADD CONSTRAINT content_reactions_single_target CHECK (num_nonnulls(ply_id, ply_comment_id) = 1)');
        }

        Schema::create('ply_comment_attachments', function (Blueprint $table) {
            $table->id();
            $table->char('attachment_id', 22)->unique();
            $table->foreignId('ply_comment_id')->constrained('ply_comments')->cascadeOnDelete();
            $table->enum('media_type', ['image', 'video']);
            $table->string('path', 2048);
            $table->string('thumbnail_path', 2048)->nullable();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('thumbnail_size')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->enum('status', ['pending', 'processing', 'ready', 'failed'])->default('pending');
            $table->timestamp('created_at')->useCurrent();
            $table->string('archive_disk', 32)->nullable();
            $table->string('archive_path', 2048)->nullable();
            $table->softDeletes();
        });

        $this->installCountTriggers();
    }

    public function installCountTriggers(): void
    {
        $this->createCountTriggers('ply_comments', 'ply_id, deleted_at',
            'OLD.ply_id = NEW.ply_id AND (OLD.deleted_at IS NULL) = (NEW.deleted_at IS NULL)',
            fn (string $row, string $sign) => "
                UPDATE plys SET comments_count = comments_count $sign 1
                WHERE id = $row.ply_id AND $row.deleted_at IS NULL;"
        );
        $this->createCountTriggers('content_reactions', 'ply_id, ply_comment_id, reaction',
            'COALESCE(OLD.ply_id, 0) = COALESCE(NEW.ply_id, 0)
             AND COALESCE(OLD.ply_comment_id, 0) = COALESCE(NEW.ply_comment_id, 0)
             AND OLD.reaction = NEW.reaction',
            function (string $row, string $sign): string {
                $sql = '';
                foreach (['plys' => 'ply_id', 'ply_comments' => 'ply_comment_id'] as $table => $key) {
                    $sql .= "
                        UPDATE $table SET
                            good_reactions_count = good_reactions_count $sign CASE WHEN $row.reaction = 'good' THEN 1 ELSE 0 END,
                            bad_reactions_count = bad_reactions_count $sign CASE WHEN $row.reaction = 'bad' THEN 1 ELSE 0 END
                        WHERE id = $row.$key;";
                }
                return $sql;
            }
        );
    }

    private function createCountTriggers(string $table, string $columns, string $unchanged, Closure $delta): void
    {
        $remove = $delta('OLD', '-');
        $add = $delta('NEW', '+');
        $name = "maintain_{$table}_counts";
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER {$name}_insert AFTER INSERT ON $table BEGIN $add END");
            DB::unprepared("CREATE TRIGGER {$name}_delete AFTER DELETE ON $table BEGIN $remove END");
            DB::unprepared("CREATE TRIGGER {$name}_update AFTER UPDATE OF $columns ON $table
                WHEN NOT ($unchanged) BEGIN $remove $add END");
            return;
        }

        DB::unprepared("CREATE FUNCTION $name() RETURNS trigger LANGUAGE plpgsql AS \$fn\$
            BEGIN
                IF TG_OP = 'UPDATE' AND ($unchanged) THEN RETURN NULL; END IF;
                IF TG_OP <> 'INSERT' THEN $remove END IF;
                IF TG_OP <> 'DELETE' THEN $add END IF;
                RETURN NULL;
            END; \$fn\$");
        DB::unprepared("CREATE TRIGGER $name AFTER INSERT OR DELETE OR UPDATE OF $columns ON $table
            FOR EACH ROW EXECUTE FUNCTION $name()");
    }

    public function down(): void
    {
        Schema::dropIfExists('ply_comment_attachments');
        Schema::dropIfExists('content_reactions');
        Schema::dropIfExists('ply_comments');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION maintain_content_reactions_counts()');
            DB::statement('DROP FUNCTION maintain_ply_comments_counts()');
        }
        Schema::dropIfExists('ply_attachments');
        Schema::dropIfExists('plys');
        Schema::dropIfExists('post_request_contexts');
        Schema::dropIfExists('link_card_ratings');
        Schema::dropIfExists('link_card_sources');
        Schema::dropIfExists('link_cards');
    }
};
