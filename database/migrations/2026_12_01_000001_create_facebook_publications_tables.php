<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema, DB};

class CreateFacebookPublicationsTables extends Migration
{
    public function up()
    {
        Schema::create('facebook_publication_settings', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->unsignedInteger('id')->primary();
            $t->boolean('enabled')->default(false);
            $t->boolean('show_price')->default(true);
            $t->unsignedInteger('recent_days')->default(14);
            $t->unsignedInteger('new_days')->default(7);
            $t->text('template');
            $t->timestamps();
        });
        Schema::create('facebook_publication_slots', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->bigIncrements('id');
            $t->string('time', 5);
            $t->string('rule', 20);
            $t->unsignedBigInteger('category_id')->nullable();
            $t->boolean('enabled')->default(true);
            $t->timestamps();
        });
        Schema::create('facebook_publications', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->bigIncrements('id');
            $t->string('occurrence_key', 100)->unique();
            $t->unsignedBigInteger('slot_id')->nullable()->index();
            $t->unsignedBigInteger('product_id')->nullable()->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('origin', 12);
            $t->string('status', 24)->index();
            $t->string('product_name')->nullable();
            $t->text('caption')->nullable();
            $t->string('photo')->nullable();
            $t->string('fingerprint', 64)->nullable();
            $t->string('page_id')->nullable();
            $t->string('facebook_id', 100)->nullable();
            $t->string('facebook_photo_id', 100)->nullable();
            $t->string('reason', 255)->nullable();
            $t->timestamp('attempted_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
            $t->index(['product_id', 'published_at']);
        });
        $now = now();
        DB::table('facebook_publication_settings')->insert([
            'id' => 1, 'enabled' => false, 'show_price' => true, 'recent_days' => 14, 'new_days' => 7,
            'template' => "{descripcion}\n{categoria}\n{material}\n{precio}\n\nConoce esta pieza en nuestro catálogo:\n{enlace}\n\n{tienda}",
            'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach ([['10:00', 'newest', true], ['15:00', 'category', true], ['19:00', 'unseen', false]] as $slot) {
            DB::table('facebook_publication_slots')->insert([
                'time' => $slot[0], 'rule' => $slot[1], 'enabled' => $slot[2], 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        foreach (['manage_facebook' => 'Administrar Publicaciones de Facebook', 'publish_facebook' => 'Publicar y revisar envíos de Facebook'] as $slug => $name) {
            $id = DB::table('permissions')->insertGetId(['slug' => $slug, 'name' => $name, 'description' => $name, 'created_at' => $now, 'updated_at' => $now]);
            foreach (DB::table('roles')->where('slug', 'admin')->pluck('id') as $roleId) {
                DB::table('permission_role')->insert(['permission_id' => $id, 'role_id' => $roleId]);
            }
        }
    }

    public function down()
    {
        $ids = DB::table('permissions')->whereIn('slug', ['manage_facebook', 'publish_facebook'])->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        Schema::dropIfExists('facebook_publications');
        Schema::dropIfExists('facebook_publication_slots');
        Schema::dropIfExists('facebook_publication_settings');
    }
}
