<?php

use App\Mail\CourseEnrollmentMail;
use App\Models\OrgCompany;
use App\Models\OrgCourse;
use App\Models\OrgCourseEnrollment;
use App\Models\OrgSale;
use App\Models\User;
use App\Services\Academy\CourseEnrollmentService;
use App\Support\SafeMail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas necesarias.
beforeEach(function () {
    Mail::fake();

    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password');
        $table->rememberToken();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('user_profiles', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id');
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('org_companies', function (Blueprint $table) {
        $table->id();
        $table->string('uid');
        $table->string('name');
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('org_courses', function (Blueprint $table) {
        $table->id();
        $table->string('uid')->nullable();
        $table->foreignId('org_company_id');
        $table->string('title');
        $table->string('slug')->nullable();
        $table->string('type')->default('course');
        $table->boolean('is_free')->default(false);
        $table->decimal('price', 10, 2)->default(0);
        $table->string('status')->default('published');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('org_course_enrollments', function (Blueprint $table) {
        $table->id();
        $table->foreignId('org_company_id');
        $table->foreignId('user_id');
        $table->foreignId('org_course_id');
        $table->string('source');
        $table->string('status');
        $table->timestamp('enrolled_at')->nullable();
        $table->timestamp('expires_at')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('org_customers', function (Blueprint $table) {
        $table->id();
        $table->string('uid')->nullable();
        $table->foreignId('org_company_id');
        $table->foreignId('user_id')->nullable();
        $table->string('contact_id')->nullable();
        $table->string('first_name')->nullable();
        $table->string('last_name')->nullable();
        $table->string('email')->nullable();
        $table->string('phone')->nullable();
        $table->json('metadata')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('org_sales', function (Blueprint $table) {
        $table->id();
        $table->string('uid')->nullable();
        $table->foreignId('org_company_id');
        $table->foreignId('org_customer_id')->nullable();
        $table->foreignId('org_service_id')->nullable();
        $table->string('source_type')->nullable();
        $table->string('source_id')->nullable();
        $table->string('customer_origin')->nullable();
        $table->string('product_name')->nullable();
        $table->decimal('total_amount', 10, 2)->default(0);
        $table->string('payment_status')->nullable();
        $table->string('referral_code')->nullable();
        $table->decimal('commission_amount', 10, 2)->default(0);
        $table->string('commission_status')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    $this->company = OrgCompany::forceCreate(['name' => 'YEL Academy']);
    $this->user = User::forceCreate(['name' => 'Ana López', 'email' => 'ana@example.com', 'password' => 'x']);
    $this->course = OrgCourse::forceCreate([
        'org_company_id' => $this->company->id,
        'title' => 'Compra tu primera casa',
        'price' => 1000,
    ]);
    $this->service = app(CourseEnrollmentService::class);
});

function courseStripeSession(array $ctx, string $id = 'cs_test_1'): array
{
    return [
        'id' => $id,
        'amount_total' => 100000,
        'payment_status' => 'paid',
        'metadata' => [
            'type' => 'course_purchase',
            'user_id' => $ctx['user']->id,
            'course_id' => $ctx['course']->id,
            'company_id' => $ctx['company']->id,
        ],
    ];
}

it('manda el correo de curso de pago al comprar con Stripe', function () {
    $this->service->processCourseCheckout(courseStripeSession(['user' => $this->user, 'course' => $this->course, 'company' => $this->company]));

    expect(OrgCourseEnrollment::where('status', 'active')->count())->toBe(1);
    Mail::assertQueued(CourseEnrollmentMail::class, fn ($mail) => $mail->paid && $mail->hasTo('ana@example.com'));
});

it('ignora el aviso repetido de Stripe: una sola venta y un solo correo', function () {
    $session = courseStripeSession(['user' => $this->user, 'course' => $this->course, 'company' => $this->company]);

    $this->service->processCourseCheckout($session);
    $this->service->processCourseCheckout($session);

    expect(OrgSale::count())->toBe(1);
    Mail::assertQueuedCount(1);
});

it('no repite el correo si el curso ya estaba activo (restaurar compras)', function () {
    $first = $this->service->enrollAndNotify($this->user, $this->course, $this->company, 'revenuecat', true);
    $second = $this->service->enrollAndNotify($this->user, $this->course, $this->company, 'revenuecat', true);

    expect($first)->toBeTrue()->and($second)->toBeFalse();
    Mail::assertQueuedCount(1);
});

it('el correo de curso gratis sigue diciendo acceso gratuito', function () {
    $this->service->enrollAndNotify($this->user, $this->course, $this->company, 'free', false);

    Mail::assertQueued(CourseEnrollmentMail::class, fn ($mail) => ! $mail->paid);
});

it('el texto cambia entre curso gratis y de pago', function () {
    $paid = (new CourseEnrollmentMail($this->user, $this->course, $this->company, true))->render();
    $free = (new CourseEnrollmentMail($this->user, $this->course, $this->company))->render();

    expect($paid)->toContain('tu pago se realizó con éxito')->toContain('Curso de pago')
        ->and($free)->toContain('de forma gratuita')->toContain('Acceso Gratuito');
});

it('si el correo falla, la inscripción igual queda', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Proveedor de correo caído'));

    $this->service->processCourseCheckout(courseStripeSession(['user' => $this->user, 'course' => $this->course, 'company' => $this->company]));

    expect(OrgCourseEnrollment::where('status', 'active')->count())->toBe(1)
        ->and(OrgSale::count())->toBe(1);
});

it('SafeMail devuelve false y no lanza error cuando falla el envío', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Proveedor de correo caído'));

    expect(SafeMail::send('ana@example.com', new CourseEnrollmentMail($this->user, $this->course, $this->company)))
        ->toBeFalse();
});
