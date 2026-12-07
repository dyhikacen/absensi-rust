<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebPortalAndRbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_redirects_by_role_and_enforces_rbac(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->post('/login', [
            'email' => 'admin@sekolah.sch.id',
            'password' => 'password',
        ])->assertRedirect('/admin/dashboard');

        $this->get('/admin/dashboard')->assertOk();
        $this->get('/admin/students')->assertOk();
        $this->get('/admin/classes')->assertOk();
        $this->get('/admin/settings')->assertOk();
        $this->get('/admin/attendances')->assertOk();
        $this->get('/pondok/izin')->assertRedirect('/admin/dashboard');

        $this->post('/logout')->assertRedirect('/login');

        $this->post('/login', [
            'email' => 'pondok@sekolah.sch.id',
            'password' => 'password',
        ])->assertRedirect('/pondok/izin');

        $this->get('/pondok/izin')->assertOk();
        $this->get('/admin/dashboard')->assertRedirect('/pondok/izin');
    }

    public function test_pengurus_pondok_can_submit_izin_for_santri_pondok_and_upserts_attendances(): void
    {
        $this->seed(DatabaseSeeder::class);

        $pondokUser = User::query()->where('role', 'pengurus_pondok')->firstOrFail();
        $ahmad = Student::query()->where('qr_token', 'TEST_QR_PONDOK_01')->firstOrFail();
        $siti = Student::query()->where('qr_token', 'TEST_QR_REGULER_02')->firstOrFail();
        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        // Reguler student must be rejected
        $this->actingAs($pondokUser)
            ->post('/pondok/izin', [
                'student_id' => $siti->id,
                'type' => 'sakit',
                'start_date' => $today,
                'end_date' => $today,
                'reason' => 'Demam',
            ])
            ->assertSessionHasErrors('student_id');

        // Pondok student succeeds and upserts attendances for each date
        $this->actingAs($pondokUser)
            ->post('/pondok/izin', [
                'student_id' => $ahmad->id,
                'type' => 'sakit',
                'start_date' => $today,
                'end_date' => $tomorrow,
                'reason' => 'Istirahat di UKP pondok',
            ])
            ->assertRedirect('/pondok/izin');

        $this->assertDatabaseHas('pondok_permissions', [
            'student_id' => $ahmad->id,
            'type' => 'sakit',
            'status' => 'approved',
        ]);

        $this->assertSame(
            2,
            Attendance::query()
                ->where('student_id', $ahmad->id)
                ->where('status', 'sakit')
                ->where('source', 'pondok_web')
                ->count()
        );
    }

    public function test_admin_can_toggle_suspension_reset_qr_and_render_cards(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $student = Student::query()->where('qr_token', 'TEST_QR_REGULER_02')->firstOrFail();
        $oldToken = $student->qr_token;

        $this->actingAs($admin)
            ->patch("/admin/students/{$student->id}/suspend", [
                'is_suspended' => true,
                'suspension_reason' => 'Pelanggaran disiplin',
            ])
            ->assertRedirect('/admin/students');

        $this->assertTrue($student->fresh()->is_suspended);

        $this->actingAs($admin)
            ->post("/admin/students/{$student->id}/reset-qr")
            ->assertRedirect('/admin/students');

        $this->assertNotSame($oldToken, $student->fresh()->qr_token);

        $this->actingAs($admin)->get("/admin/students/{$student->id}/card")->assertOk();
        $this->actingAs($admin)->get('/admin/students/print-cards')->assertOk();

        // Class with students cannot be deleted cleanly without crashing
        $class = SchoolClass::query()->where('name', 'X-A')->firstOrFail();
        $this->actingAs($admin)
            ->delete("/admin/classes/{$class->id}")
            ->assertRedirect('/admin/classes')
            ->assertSessionHas('error');
    }
}
