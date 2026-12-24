<?php

namespace Tests\Feature;

use App\Models\ApprovalDelegation;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Services\Employee\EmployeeService;
use App\Services\Employee\HierarchyService;
use App\Services\Report\TableExporter;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    public function test_crud_history_and_soft_delete(): void
    {
        $this->actingAs($this->user('admin-kepegawaian'));
        [$a, $b] = [OrganizationalUnit::create(['code' => 'A', 'name' => 'Unit A']), OrganizationalUnit::create(['code' => 'B', 'name' => 'Unit B'])];
        $base = ['employee_number' => 'P-1', 'nip' => '123', 'name' => 'Rina', 'email' => 'rina@example.org', 'username' => 'rina', 'role' => 'pegawai', 'unit_id' => $a->id, 'is_active' => 1];
        $this->post('/employees', $base)->assertSessionHas('temp_password');
        $e = Employee::firstWhere('nip', '123');
        $this->assertTrue($e->user->must_change_password);
        $this->post('/employees', ['nip' => '999'] + $base)->assertSessionHasErrors(['employee_number', 'username', 'email']);

        $this->put("/employees/{$e->id}", ['unit_id' => $b->id, 'change_reason' => 'Mutasi'] + $base)->assertRedirect();
        $h = $e->histories()->first();
        $this->assertSame(['mutasi', 'Unit A', 'Unit B', 'Mutasi'], [$h->event, $h->before['Unit kerja'], $h->after['Unit kerja'], $h->reason]);

        $e->attendance()->create(['work_date' => '2026-03-02', 'status' => 'hadir']);
        $this->delete("/employees/{$e->id}", ['change_reason' => 'Mengundurkan diri'])->assertRedirect('/employees');
        $this->assertSoftDeleted($e);
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertFalse($e->user->fresh()->is_active);
        $this->post("/employees/{$e->id}/restore")->assertRedirect();
        $this->assertNotSoftDeleted($e->fresh());
    }

    public function test_circular_hierarchy_is_prevented(): void
    {
        $h = app(HierarchyService::class);
        [$a, $b, $c] = Employee::factory()->count(3)->create();
        $h->assign($b, 'direct', $a->id);
        $h->assign($c, 'direct', $b->id);
        $this->assertEqualsCanonicalizing([$b->id, $c->id], $h->descendantIds($a->id));
        foreach ([[$a, $a], [$a, $b], [$a, $c]] as [$who, $boss]) {
            try {
                $h->assign($who, 'direct', $boss->id);
                $this->fail('Hierarki melingkar seharusnya ditolak');
            } catch (ValidationException $x) {
                $this->assertArrayHasKey('supervisor_id', $x->errors());
            }
        }
        $this->assertNull($a->fresh()->supervisor_id);
        $h->assign($c, 'direct', $a->id, 'Reorganisasi');
        $this->assertEquals([null, today()->toDateString()], $c->supervisorHistory()->orderByDesc('id')->get()->map(fn ($r) => $r->valid_until?->toDateString())->all());
        $this->assertCount(2, $h->tree()[0]['children']);
    }

    public function test_supervisor_only_sees_own_subordinates(): void
    {
        $boss = $this->employee('pimpinan');
        $mine = $this->employee('pegawai', ['supervisor_id' => $boss->id]);
        $deep = $this->employee('pegawai', ['supervisor_id' => $mine->id]);
        $other = $this->employee();
        $this->actingAs($boss->user)->get('/employees')->assertSee($mine->name)->assertSee($deep->name)->assertDontSee($other->name);
        $this->get("/employees/{$deep->id}")->assertOk();
        $this->get("/employees/{$other->id}")->assertForbidden();
        $this->get("/reports/employee?employee={$other->id}")->assertOk()->assertDontSee($other->nip);
        $this->actingAs($mine->user)->get("/employees/{$boss->id}")->assertForbidden();
    }

    public function test_excel_import_is_atomic_and_links_supervisors(): void
    {
        $this->actingAs($this->user('admin-kepegawaian'));
        OrganizationalUnit::create(['code' => 'FTI', 'name' => 'FTI']);
        $row = fn (array $x) => array_values(array_replace(array_fill_keys(EmployeeService::IMPORT_COLUMNS, null), $x));
        $upload = function (array $rows) {
            ob_start();
            app(TableExporter::class)->xlsx('x', EmployeeService::IMPORT_COLUMNS, $rows)->sendContent();

            return UploadedFile::fake()->createWithContent('pegawai.xlsx', ob_get_clean());
        };
        $good = $row(['id_pegawai' => 'I-1', 'nama' => 'Bawahan', 'kode_unit' => 'FTI', 'id_atasan' => 'I-2', 'email' => 'i1@example.org', 'username' => 'i1']);
        $boss = $row(['id_pegawai' => 'I-2', 'nama' => 'Atasan', 'kode_unit' => 'FTI']);
        $this->post('/employees/import', ['file' => $upload([$good, $boss, $row(['id_pegawai' => 'I-3', 'nama' => 'Salah', 'kode_unit' => 'TIDAKADA'])])])->assertSessionHasErrors('file');
        $this->assertDatabaseMissing('employees', ['employee_number' => 'I-1']);
        $this->post('/employees/import', ['file' => $upload([$good, $boss])])->assertSessionHas('success');
        $this->assertSame('I-2', Employee::firstWhere('employee_number', 'I-1')->supervisor->employee_number);
        $this->get('/employees/export')->assertOk();
    }

    public function test_delegation_requires_authority(): void
    {
        [$boss, $sub] = [$this->employee('pimpinan'), $this->employee()];
        $this->actingAs($sub->user)->post('/delegations', ['delegate_id' => $boss->id, 'valid_from' => '2026-03-03', 'valid_until' => '2026-03-09'])->assertForbidden();
        $this->actingAs($boss->user)->post('/delegations', ['delegate_id' => $sub->id, 'valid_from' => '2026-03-03', 'valid_until' => '2026-03-09'])->assertSessionHas('success');
        $this->assertSame($boss->id, ApprovalDelegation::first()->delegator_id);
    }
}
