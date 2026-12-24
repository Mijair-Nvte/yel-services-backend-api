<?php

use App\Models\CommunityGroup;
use App\Models\OrgCompany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas necesarias.
beforeEach(function () {
    config(['activitylog.enabled' => false]);

    Schema::create('org_companies', function (Blueprint $t) {
        $t->id();
        $t->string('uid')->nullable();
        $t->string('name');
        $t->foreignId('owner_id')->nullable();
        $t->boolean('is_active')->default(true);
        $t->timestamps();
        $t->softDeletes();
    });
    Schema::create('community_groups', function (Blueprint $t) {
        $t->id();
        $t->string('uid');
        $t->foreignId('org_company_id');
        $t->foreignId('created_by')->nullable();
        $t->string('name');
        $t->text('description')->nullable();
        $t->string('cover_path')->nullable();
        $t->string('join_policy');
        $t->string('post_policy');
        $t->string('comment_policy');
        $t->boolean('is_active');
        $t->integer('sort_order')->default(0);
        $t->integer('members_count')->default(0);
        $t->integer('posts_count')->default(0);
        $t->timestamp('last_post_at')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });

    [$this->company, $this->other] = array_map(function (string $name) {
        $company = (new OrgCompany)->forceFill(['uid' => "wsk_{$name}", 'name' => $name, 'is_active' => true]);
        $company->save();

        return $company;
    }, ['yel', 'otra']);

    $this->group = fn (string $name, array $data = []) => CommunityGroup::create(
        ['org_company_id' => $this->company->id, 'name' => $name] + $data
    );
    $this->url = "/api/v1/public/org-companies/{$this->company->uid}/community/groups";
});

it('muestra los grupos abiertos y con aprobación sin iniciar sesión', function () {
    ($this->group)('Con aprobación', ['join_policy' => 'approval', 'sort_order' => 2]);
    ($this->group)('Abierto', ['sort_order' => 1]);

    $response = $this->getJson($this->url)->assertOk();

    expect($response->json('data.*.name'))->toBe(['Abierto', 'Con aprobación'])
        ->and(array_keys($response->json('data.0')))->toBe([
            'uid', 'name', 'description', 'cover_url', 'join_policy', 'members_count', 'posts_count',
        ]);
});

it('no revela grupos por invitación, inactivos, borrados ni de otra empresa', function () {
    ($this->group)('Privado', ['join_policy' => 'invite']);
    ($this->group)('Inactivo', ['is_active' => false]);
    ($this->group)('Borrado')->delete();
    CommunityGroup::create(['org_company_id' => $this->other->id, 'name' => 'Ajeno']);

    $this->getJson($this->url)->assertOk()->assertExactJson(['data' => []]);
});

it('responde 404 si la empresa no existe', function () {
    $this->getJson('/api/v1/public/org-companies/nadie/community/groups')->assertNotFound();
});
