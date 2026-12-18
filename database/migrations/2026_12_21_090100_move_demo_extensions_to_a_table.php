<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A demo's extensions move from a list of names (demos.extensions) to the
 * demo_extension table, in the same order (the order of installation). A
 * name not found among the extensions is added to them, deactivated: the
 * demo keeps it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_extension', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('demo_id')->constrained()->cascadeOnDelete();
            $table->foreignId('extension_id')->constrained()->restrictOnDelete();
            $table->unique(['demo_id', 'extension_id']);
        });

        $owner = config()->string('services.github.owner');

        foreach (DB::table('demos')->orderBy('id')->get(['id', 'extensions']) as $demo) {
            /** @var object{id: int, extensions: string|null} $demo */
            $names = json_decode($demo->extensions ?? '[]', true);

            foreach (array_unique(is_array($names) ? array_filter($names, 'is_string') : []) as $name) {
                $extensionId = DB::table('extensions')->where('slug', $name)->value('id')
                    ?? DB::table('extensions')->insertGetId([
                        'slug' => $name,
                        'name' => $name,
                        'package' => "{$owner}/suitecrm-ext-{$name}",
                        'repository' => "suitecrm-ext-{$name}",
                        'requires' => '[]',
                        'active' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                DB::table('demo_extension')->insert(['demo_id' => $demo->id, 'extension_id' => $extensionId]);
            }
        }

        Schema::table('demos', function (Blueprint $table): void {
            $table->dropColumn('extensions');
        });
    }

    public function down(): void
    {
        Schema::table('demos', function (Blueprint $table): void {
            $table->json('extensions')->nullable();
        });

        foreach (DB::table('demos')->pluck('id') as $demoId) {
            $names = DB::table('demo_extension')
                ->join('extensions', 'extensions.id', '=', 'demo_extension.extension_id')
                ->where('demo_extension.demo_id', $demoId)
                ->orderBy('demo_extension.id')
                ->pluck('extensions.slug')
                ->all();

            DB::table('demos')->where('id', $demoId)->update(['extensions' => json_encode($names, JSON_THROW_ON_ERROR)]);
        }

        Schema::dropIfExists('demo_extension');
    }
};
