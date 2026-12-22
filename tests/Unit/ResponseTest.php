<?php

use Illuminate\Support\Collection;
use Laravel\Ranger\Collectors\Response;
use Laravel\Surveyor\Analyzed\MethodResult;
use Laravel\Surveyor\Analyzer\Analyzer;
use Laravel\Surveyor\Types\ArrayType;
use Laravel\Surveyor\Types\ClassType;
use Laravel\Surveyor\Types\Contracts\Type as TypeContract;
use Laravel\Surveyor\Types\Entities\JsonResponse;
use Laravel\Surveyor\Types\Entities\ResourceResponse;
use Laravel\Surveyor\Types\Type;

it('preserves resource payload types', function (TypeContract $data) {
    $result = new MethodResult('show');
    $result->addReturnType(new ResourceResponse(
        resourceClass: 'App\\Http\\Resources\\UserResource',
        data: $data,
    ), 1);

    $collector = new class(app(Analyzer::class)) extends Response
    {
        public function getResourceResponse(MethodResult $result): array
        {
            return parent::getResourceResponse($result);
        }
    };

    $responses = $collector->getResourceResponse($result);

    expect($responses)->toHaveCount(1);
    expect($responses[0]->data)->toEqual($data);
})->with([
    'list' => fn () => Type::arrayShape(Type::int(), Type::array(['id' => Type::int()])),
    'keyed collection' => fn () => Type::arrayShape(Type::string(), Type::array(['id' => Type::int()])),
    'union' => fn () => Type::union(
        Type::array(['id' => Type::int()]),
        Type::array(['message' => Type::string()]),
    ),
]);

it('reads what a controller sends as JSON', function (TypeContract $returned, array|TypeContract $data) {
    $result = new MethodResult('show');
    $result->addReturnType($returned, 1);

    $collector = new class(app(Analyzer::class)) extends Response
    {
        public function jsonFrom(MethodResult $result): array
        {
            return [...$this->getJsonResponse($result), ...$this->getArrayableClassResponse($result)];
        }
    };

    expect(array_map(fn ($response) => $response->data, $collector->jsonFrom($result)))->toEqual([$data]);
})->with([
    'response()->json()' => fn () => [new JsonResponse(new ArrayType(['id' => Type::int()])), ['id' => Type::int()]],
    'a list' => fn () => [$list = Type::arrayShape(Type::int(), Type::string()), $list],
    'a collection' => fn () => [$collection = new ClassType(Collection::class), $collection],
]);
