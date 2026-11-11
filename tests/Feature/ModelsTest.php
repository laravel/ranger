<?php

use App\Models\ApiResponse;
use App\Models\AttributeVisibility;
use App\Models\Author;
use App\Models\Comment;
use App\Models\Invoice;
use App\Models\Post;
use App\Models\Shelf;
use App\Models\User;
use App\Models\Visibility;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Ranger\Collectors\Models;
use Laravel\Ranger\Components\Model;
use Laravel\Surveyor\Types\ArrayType;
use Laravel\Surveyor\Types\ClassType;
use Laravel\Surveyor\Types\IntersectionType;
use Laravel\Surveyor\Types\IntType;
use Laravel\Surveyor\Types\MixedType;
use Laravel\Surveyor\Types\Type;
use Laravel\Surveyor\Types\UnionType;

beforeEach(function () {
    $this->collector = app(Models::class);
});

describe('model collection', function () {
    it('collects models from the application', function () {
        $models = $this->collector->collect();

        expect($models)->not->toBeEmpty();
    });

    it('finds the User model', function () {
        $models = $this->collector->collect();
        $userModel = $models->first(fn (Model $m) => $m->name === User::class);

        expect($userModel)->not->toBeNull();
        expect($userModel)->toBeInstanceOf(Model::class);
    });

    it('finds a model whose base class comes from a package', function () {
        $models = $this->collector->collect();

        expect($models->first(fn (Model $m) => $m->name === Invoice::class))->not->toBeNull();
    });

    it('finds the Post model', function () {
        $models = $this->collector->collect();
        $postModel = $models->first(fn (Model $m) => $m->name === Post::class);

        expect($postModel)->not->toBeNull();
        expect($postModel)->toBeInstanceOf(Model::class);
    });
});

describe('model attributes', function () {
    it('captures model attributes', function () {
        $models = $this->collector->collect();
        $userModel = $models->first(fn (Model $m) => $m->name === User::class);

        $attributes = $userModel->getAttributes();

        expect($attributes)->not->toBeEmpty();
    });
});

describe('model relations', function () {
    it('captures relations from models', function () {
        $models = $this->collector->collect();
        $userModel = $models->first(fn (Model $m) => $m->name === User::class);

        $relations = $userModel->getRelations();

        expect($relations)->toBeArray();
    });

    it('captures belongsTo relations on Post model', function () {
        $models = $this->collector->collect();
        $postModel = $models->first(fn (Model $m) => $m->name === Post::class);

        $relations = $postModel->getRelations();

        expect($relations)->toBeArray();
        if (count($relations) > 0) {
            expect($relations)->toHaveKey('user');
        }
    });

    it('resolves belongsTo relation to a nullable related model class', function () {
        $models = $this->collector->collect();
        $postModel = $models->first(fn (Model $m) => $m->name === Post::class);

        $relations = $postModel->getRelations();

        expect($relations)->toHaveKey('user');
        expect($relations['user'])->toBeInstanceOf(ClassType::class);
        expect($relations['user']->value)->toBe(User::class);
        expect($relations['user']->isNullable())->toBeTrue();
    });

    it('adds the pivot to the models of a many-to-many relation', function () {
        $relation = $this->collector->collect()->first(fn (Model $m) => $m->name === Post::class)->getRelations()['likers'];

        expect($relation)->toBeInstanceOf(ArrayType::class)
            ->and($relation->isOptional())->toBeTrue()
            ->and($relation->value[0])->toBeInstanceOf(IntersectionType::class)
            ->and($relation->value[0]->types[0]->value)->toBe(User::class)
            ->and($relation->value[0]->types[1]->value['pivot']->keys())->toBe(['post_id', 'user_id', 'reaction']);
    });

    it('resolves hasMany relation to an array of the related model', function () {
        $models = $this->collector->collect();
        $userModel = $models->first(fn (Model $m) => $m->name === User::class);

        $relations = $userModel->getRelations();

        expect($relations)->toHaveKey('posts');
        expect($relations['posts'])->toBeInstanceOf(ArrayType::class);
        expect($relations['posts']->value[0])->toBeInstanceOf(ClassType::class);
        expect($relations['posts']->value[0]->value)->toBe(Post::class);
    });

    it('resolves hasOne relation to a nullable related model class', function () {
        $models = $this->collector->collect();
        $userModel = $models->first(fn (Model $m) => $m->name === User::class);

        $relations = $userModel->getRelations();

        expect($relations)->toHaveKey('post');
        expect($relations['post'])->toBeInstanceOf(ClassType::class);
        expect($relations['post']->value)->toBe(Post::class);
        expect($relations['post']->isNullable())->toBeTrue();
    });
});

describe('model lookup', function () {
    it('can get a specific model by name', function () {
        $this->collector->collect();

        $userModel = $this->collector->get(User::class);

        expect($userModel)->not->toBeNull();
        expect($userModel->name)->toBe(User::class);
    });

    it('returns null for non-existent models', function () {
        $this->collector->collect();

        $result = $this->collector->get('NonExistent\\Model');

        expect($result)->toBeNull();
    });
});

describe('eager loading', function () {
    it('marks eager loaded relations as required', function () {
        $models = $this->collector->collect();
        $commentModel = $models->first(fn (Model $m) => $m->name === Comment::class);

        $relations = $commentModel->getRelations();

        expect($relations)->toHaveKey('post');
        expect($relations['post']->required)->toBeTrue();
    });

    it('marks non-eager loaded relations as not required', function () {
        $models = $this->collector->collect();
        $postModel = $models->first(fn (Model $m) => $m->name === Post::class);

        $relations = $postModel->getRelations();

        expect($relations)->toHaveKey('user');
        expect($relations['user']->required)->toBeFalse();
    });

    it('matches eager load relations using snake_case version of method name', function () {
        $models = $this->collector->collect();
        $commentModel = $models->first(fn (Model $m) => $m->name === Comment::class);

        $relations = $commentModel->getRelations();

        expect($relations)->toHaveKey('authoredBy');
        expect($relations['authoredBy']->required)->toBeTrue();
    });
});

describe('relation counts', function () {
    beforeEach(fn () => forgetAnalysis());

    afterEach(fn () => forgetAnalysis());

    it('adds an integer attribute for each relation in $withCount', function () {
        $models = $this->collector->collect();
        $author = $models->first(fn (Model $m) => $m->name === Author::class);

        $attributes = $author->getAttributes();

        expect($attributes)->toHaveKey('posts_count');
        expect($attributes['posts_count'])->toBeInstanceOf(IntType::class);
        expect($attributes['posts_count']->required)->toBeTrue();
        expect($attributes['posts_count']->isNullable())->toBeFalse();
    });

    it('names the count after the snake cased relation', function () {
        $models = $this->collector->collect();
        $author = $models->first(fn (Model $m) => $m->name === Author::class);

        expect($author->getAttributes())->toHaveKey('published_posts_count');
        expect($author->getAttributes()['published_posts_count'])->toBeInstanceOf(IntType::class);
    });

    it('uses the alias of a relation counted with an as clause', function () {
        $models = $this->collector->collect();
        $author = $models->first(fn (Model $m) => $m->name === Author::class);

        expect($author->getAttributes())->toHaveKey('drafts_count');
        expect($author->getAttributes()['drafts_count'])->toBeInstanceOf(IntType::class);
    });

    it('keeps the type of a count attribute the model declares itself', function () {
        $models = $this->collector->collect();
        $author = $models->first(fn (Model $m) => $m->name === Author::class);

        expect($author->getAttributes()['comments_count']->isNullable())->toBeTrue();
    });

    it('keeps the counts required when every column is known', function () {
        Schema::create('authors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        $author = $this->collector->collect()->first(fn (Model $m) => $m->name === Author::class);

        expect($author->hasUnknownColumns())->toBeFalse();
        expect($author->getAttributes()['posts_count']->isOptional())->toBeFalse();
        expect($author->getAttributes()['comments_count']->isOptional())->toBeFalse();
    });
});

describe('serialization visibility', function () {
    it('captures the $hidden list from the model', function () {
        $models = $this->collector->collect();
        $userModel = $models->first(fn (Model $m) => $m->name === User::class);

        expect($userModel->getHidden())->toBe(['password', 'remember_token']);
    });

    it('captures the $visible list from the model', function () {
        $models = $this->collector->collect();
        $visibility = $models->first(fn (Model $m) => $m->name === Visibility::class);

        expect($visibility->getVisible())->toBe(['id', 'name', 'display_name']);
    });

    it('captures the $appends list from the model', function () {
        $models = $this->collector->collect();
        $visibility = $models->first(fn (Model $m) => $m->name === Visibility::class);

        expect($visibility->getAppends())->toBe(['display_name']);
    });

    it('marks an accessor outside $appends as optional', function () {
        $visibility = $this->collector->collect()->first(fn (Model $m) => $m->name === Visibility::class);
        $attributes = $visibility->getAttributes();

        expect($attributes['display_name']->isOptional())->toBeFalse();
        expect($attributes['initials']->isOptional())->toBeTrue();
    });

    it('defaults visibility lists to empty arrays when undefined', function () {
        $models = $this->collector->collect();
        $postModel = $models->first(fn (Model $m) => $m->name === Post::class);

        expect($postModel->getHidden())->toBe([]);
        expect($postModel->getVisible())->toBe([]);
        expect($postModel->getAppends())->toBe([]);
    });

    it('filters $hidden attributes out of visibleProperties()', function () {
        $models = $this->collector->collect();
        $userModel = $models->first(fn (Model $m) => $m->name === User::class);

        $visible = $userModel->visibleProperties();

        expect($visible)->not->toHaveKey('password');
        expect($visible)->not->toHaveKey('remember_token');
        expect($visible)->toHaveKey('email');
    });

    it('treats $visible as a whitelist in visibleProperties()', function () {
        $models = $this->collector->collect();
        $visibility = $models->first(fn (Model $m) => $m->name === Visibility::class);

        $visible = $visibility->visibleProperties();

        expect(array_keys($visible))->toEqualCanonicalizing(['id', 'name', 'display_name']);
        expect($visible)->not->toHaveKey('secret');
        expect($visible)->not->toHaveKey('internal_note');
    });

    it('captures visible list from the model #[Visible] attribute', function () {
        $models = $this->collector->collect();
        $model = $models->first(fn (Model $m) => $m->name === AttributeVisibility::class);

        expect($model->getVisible())->toEqualCanonicalizing(['name', 'id', 'email']);
    });

    it('captures hidden list from the model #[Hidden] attribute', function () {
        $models = $this->collector->collect();
        $model = $models->first(fn (Model $m) => $m->name === AttributeVisibility::class);

        expect($model->getHidden())->toEqualCanonicalizing(['remember_token', 'password']);
    });

    it('captures appends list from the model #[Appends] attribute', function () {
        $models = $this->collector->collect();
        $model = $models->first(fn (Model $m) => $m->name === AttributeVisibility::class);

        expect($model->getAppends())->toEqualCanonicalizing(['avatar_url', 'full_name']);
    });
});

describe('documented properties', function () {
    beforeEach(fn () => forgetAnalysis());

    afterEach(fn () => forgetAnalysis());

    it('may leave out one that no column backs, such as a count', function () {
        Schema::create('shelves', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        $attributes = $this->collector->collect()->first(fn (Model $m) => $m->name === Shelf::class)->getAttributes();

        expect($attributes['name']->isOptional())->toBeFalse();
        expect($attributes['books_count']->isOptional())->toBeTrue();
    });

    it('keeps them all when the columns are unknown', function () {
        $attributes = $this->collector->collect()->first(fn (Model $m) => $m->name === Shelf::class)->getAttributes();

        expect($attributes['name']->isOptional())->toBeFalse();
        expect($attributes['books_count']->isOptional())->toBeFalse();
    });

    it('keeps them all when only some columns are known', function () {
        $directory = sys_get_temp_dir().'/ranger_'.bin2hex(random_bytes(6));
        mkdir($directory);
        file_put_contents($directory.'/2024_01_01_000000_shelves.php', <<<'PHP'
            <?php
            return new class extends Illuminate\Database\Migrations\Migration {
                public function up() {
                    Schema::create('shelves', function ($table) { $table->id(); $table->string($name); });
                }
            };
            PHP);
        app('migrator')->path($directory);

        $model = $this->collector->collect()->first(fn (Model $m) => $m->name === Shelf::class);

        unlink($directory.'/2024_01_01_000000_shelves.php');
        rmdir($directory);

        expect($model->hasUnknownColumns())->toBeTrue()
            ->and($model->getAttributes())->toHaveKey('id')
            ->and($model->getAttributes()['books_count']->isOptional())->toBeFalse();
    });
});

it('points a morphTo relation at every model its docblock names', function () {
    $relations = $this->collector->collect()->first(fn (Model $m) => $m->name === Shelf::class)->getRelations();
    $models = array_filter($relations['keeper']->types, fn ($type) => $type instanceof ClassType);

    expect(array_values(array_map(fn (ClassType $type) => $type->value, $models)))->toEqualCanonicalizing([Post::class, User::class]);
    expect($relations['keeper']->isNullable())->toBeTrue();
    expect($relations['location'])->toBeInstanceOf(MixedType::class);
});

it('lets a relation share the name of a column', function () {
    $model = new Model(Shelf::class);
    $model->addAttribute('owner', Type::string());
    $model->addRelation('owner', (new ClassType(User::class))->optional());

    $owner = $model->visibleProperties()['owner'];

    expect($owner)->toBeInstanceOf(UnionType::class);
    expect($owner->isOptional())->toBeFalse();
    expect($owner->types)->toHaveCount(2);
});

describe('snake case attributes', function () {
    it('defaults to snake casing attributes', function () {
        $models = $this->collector->collect();
        $userModel = $models->first(fn (Model $m) => $m->name === User::class);

        expect($userModel->snakeCaseAttributes())->toBeTrue();
    });

    it('respects models that disable snake casing', function () {
        $models = $this->collector->collect();
        $apiResponseModel = $models->first(fn (Model $m) => $m->name === ApiResponse::class);

        expect($apiResponseModel->snakeCaseAttributes())->toBeFalse();
    });
});
