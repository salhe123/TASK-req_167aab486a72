<?php

use App\Models\DeliveryRequest;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\LexSeed;


/**
 * Verifies that every major business tenant table is fail-closed:
 * an empty app.tenant_id context must return zero rows.
 *
 * Laravel connects as the bootstrap user `lexroute` (SUPERUSER) which
 * bypasses RLS. Each `expect($count)->toBe(0)` check switches to the
 * non-superuser role `lexroute_rls` so RLS policies actually filter.
 */
function rlsCount(string $table): int
{
    DB::statement('SET ROLE lexroute_rls');
    try {
        return DB::table($table)->count();
    } finally {
        DB::statement('RESET ROLE');
    }
}

it('fail-closed RLS for delivery_requests: empty context returns zero rows', function () {
    $t  = LexSeed::tenant();
    $at = LexSeed::user($t, 'pw!23456789012');
    $co = LexSeed::user($t, 'pw!23456789012');
    LexSeed::give($at, 'Attorney');
    LexSeed::give($co, 'Courier');
    LexSeed::serviceTier($t, 'STANDARD', 240);
    LexSeed::deliveryRequest($t, $at, $co, DeliveryRequest::SUBMITTED);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");
    expect(rlsCount('delivery_requests'))->toBe(0);
});

it('fail-closed RLS for locations: empty context returns zero rows', function () {
    $t = LexSeed::tenant();
    LexSeed::location($t, ['label' => 'TestLoc']);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");
    expect(rlsCount('locations'))->toBe(0);
});

it('fail-closed RLS for allow_block_list_entries: empty context returns zero rows', function () {
    $t  = LexSeed::tenant();
    $at = LexSeed::user($t, 'pw!23456789012');
    LexSeed::block($t, 'COURIER', $at->id, $at);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");
    expect(rlsCount('allow_block_list_entries'))->toBe(0);
});

it('fail-closed RLS for training_questions: empty context returns zero rows', function () {
    $t = LexSeed::tenant();
    DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$t->id]);
    DB::table('training_questions')->insert([
        'id' => (string) Str::uuid(), 'tenant_id' => $t->id, 'status' => 'DRAFT',
    ]);
    expect(DB::table('training_questions')->count())->toBe(1);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");
    expect(rlsCount('training_questions'))->toBe(0);
});

it('fail-closed RLS for route_stops: empty context returns zero rows', function () {
    $t  = LexSeed::tenant();
    $at = LexSeed::user($t, 'pw!23456789012');
    $co = LexSeed::user($t, 'pw!23456789012');
    LexSeed::give($at, 'Attorney');
    LexSeed::give($co, 'Courier');
    LexSeed::serviceTier($t, 'STANDARD', 240);
    $req = LexSeed::deliveryRequest($t, $at, $co, DeliveryRequest::ASSIGNED);
    $loc = LexSeed::location($t, ['label' => 'Stop']);

    DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$t->id]);
    DB::table('route_stops')->insert([
        'id'                  => (string) Str::uuid(),
        'tenant_id'           => $t->id,
        'delivery_request_id' => $req->id,
        'sequence'            => 10,
        'location_id'         => $loc->id,
        'stop_type'           => 'PICKUP',
    ]);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");
    expect(rlsCount('route_stops'))->toBe(0);
});

it('cross-tenant isolation: tenantB cannot see tenantA delivery_requests', function () {
    $tA = LexSeed::tenant();
    $tB = LexSeed::tenant();
    $at = LexSeed::user($tA, 'pw!23456789012');
    $co = LexSeed::user($tA, 'pw!23456789012');
    LexSeed::give($at, 'Attorney');
    LexSeed::give($co, 'Courier');
    LexSeed::serviceTier($tA, 'STANDARD', 240);
    LexSeed::deliveryRequest($tA, $at, $co, DeliveryRequest::SUBMITTED);

    // TenantB context: tenantA row must be invisible.
    DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$tB->id]);
    expect(rlsCount('delivery_requests'))->toBe(0);

    // TenantA context: the row is visible.
    DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$tA->id]);
    expect(rlsCount('delivery_requests'))->toBe(1);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");
});

it('fail-closed RLS for service_tiers: empty context returns zero rows', function () {
    $t = LexSeed::tenant();
    LexSeed::serviceTier($t, 'STANDARD', 240);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");
    expect(rlsCount('service_tiers'))->toBe(0);
});

it('fail-closed RLS for ops_review_queue: empty context returns zero rows', function () {
    $t = LexSeed::tenant();
    DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$t->id]);
    DB::table('ops_review_queue')->insert([
        'id'          => (string) Str::uuid(),
        'tenant_id'   => $t->id,
        'rule_code'   => 'TEST_RULE',
        'status'      => 'OPEN',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");
    expect(rlsCount('ops_review_queue'))->toBe(0);
});

it('fail-closed RLS for backup_archives: empty context returns zero rows', function () {
    $t = LexSeed::tenant();
    DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$t->id]);
    DB::table('backup_archives')->insert([
        'id'            => (string) Str::uuid(),
        'tenant_id'     => $t->id,
        'path'          => '/tmp/fake.enc',
        'manifest_hash' => str_repeat('0', 64),
        'bytes'         => 0,
        'created_at'    => now(),
    ]);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");
    expect(rlsCount('backup_archives'))->toBe(0);
});

it('fail-closed RLS for training_question_versions: empty context returns zero rows', function () {
    $t = LexSeed::tenant();
    DB::statement("SELECT set_config('app.tenant_id', ?, false)", [$t->id]);
    $qid = (string) Str::uuid();
    DB::table('training_questions')->insert([
        'id' => $qid, 'tenant_id' => $t->id, 'status' => 'DRAFT',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('training_question_versions')->insert([
        'id'          => (string) Str::uuid(),
        'tenant_id'   => $t->id,
        'question_id' => $qid,
        'version_no'  => 1,
        'prompt_html' => '<p>Q</p>',
        'answer_html' => '<p>A</p>',
        'difficulty'  => 'MEDIUM',
        'created_at'  => now(),
    ]);

    DB::statement("SELECT set_config('app.tenant_id', '', false)");
    expect(rlsCount('training_question_versions'))->toBe(0);
});
