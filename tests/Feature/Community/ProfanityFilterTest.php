<?php

use App\Models\CommunityBannedWord;
use App\Models\OrgCompany;
use App\Rules\CommunityCleanText;
use App\Services\Community\ProfanityFilter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

beforeEach(function () {
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->timestamps();
    });
    Schema::create('org_companies', function (Blueprint $t) {
        $t->id();
        $t->string('uid')->nullable();
        $t->string('name');
        $t->timestamps();
        $t->softDeletes();
    });
    (require database_path('migrations/2026_12_30_100000_create_community_banned_words_table.php'))->up();

    $this->company = OrgCompany::forceCreate(['name' => 'YEL']);
    $this->filter = app(ProfanityFilter::class);
});

it('bloquea groserías aunque vengan disfrazadas', function (string $text) {
    expect($this->filter->isClean($text, $this->company->id))->toBeFalse();
})->with([
    'normal' => 'Eres un pendejo',
    'mayúsculas y plural' => 'PENDEJOS todos',
    'letras repetidas' => 'qué pendeeeejo',
    'números' => 'p3nd3jo',
    'símbolos' => 'qué put@',
    'acentos' => 'cabrón',
    'frase' => 'hijo de puta',
    'inglés' => 'this is bullshit',
]);

it('no bloquea palabras normales que contienen una grosería', function (string $text) {
    expect($this->filter->isClean($text, $this->company->id))->toBeTrue();
})->with([
    'Compré una computadora nueva',
    'Tuvimos una disputa con el vendedor',
    'Hoy firmé mi primera hipoteca',
    'Mi perro se llama Max',
]);

it('aplica las palabras que agrega la empresa y solo a esa empresa', function () {
    $other = OrgCompany::forceCreate(['name' => 'Otra']);
    CommunityBannedWord::create([
        'org_company_id' => $this->company->id,
        'word' => 'Estafa',
        'normalized' => $this->filter->normalize('Estafa'),
    ]);
    ProfanityFilter::forget($this->company->id);

    expect($this->filter->isClean('Esto es una estafa', $this->company->id))->toBeFalse()
        ->and($this->filter->isClean('Esto es una estafa', $other->id))->toBeTrue();
});

it('la regla de validación devuelve el mensaje en español', function () {
    $validator = Validator::make(['body' => 'pinche pendejo'], ['body' => [new CommunityCleanText($this->company->id)]]);

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('body'))->toBe(config('community_filter.message'));
});

it('el dashboard agrega, rechaza repetidas y borra palabras', function () {
    $controller = app(\App\Http\Controllers\Api\Community\Admin\AdminBannedWordController::class);
    $uid = $this->company->fresh()->uid;

    $controller->store(\Illuminate\Http\Request::create('/', 'POST', ['word' => 'Fraude']), $uid);
    expect($this->filter->isClean('esto es un fraude', $this->company->id))->toBeFalse();

    expect(fn () => $controller->store(\Illuminate\Http\Request::create('/', 'POST', ['word' => 'FRAUDE']), $uid))
        ->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => $controller->store(\Illuminate\Http\Request::create('/', 'POST', ['word' => 'pendejo']), $uid))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $list = $controller->index($uid)->getData(true)['data'];
    expect($list['words'])->toHaveCount(1)->and($list['default_words'])->toContain('pendejo');

    $controller->destroy($uid, $list['words'][0]['id']);
    expect($this->filter->isClean('esto es un fraude', $this->company->id))->toBeTrue();
});
