<?php

namespace Laravel\Ranger\Collectors;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Enumerable;
use Laravel\Ranger\Components\JsonApiResponse;
use Laravel\Ranger\Components\JsonResponse;
use Laravel\Ranger\Components\ResourceResponse;
use Laravel\Ranger\Support\AnalyzesRoutes;
use Laravel\Surveyor\Analyzed\MethodResult;
use Laravel\Surveyor\Analyzer\Analyzer;
use Laravel\Surveyor\Analyzer\ArrayableResolver;
use Laravel\Surveyor\Types\ArrayShapeType;
use Laravel\Surveyor\Types\ArrayType;
use Laravel\Surveyor\Types\ClassType;
use Laravel\Surveyor\Types\Entities\InertiaRender;
use Laravel\Surveyor\Types\Entities\JsonApiResourceResponse as SurveyorJsonApiResourceResponse;
use Laravel\Surveyor\Types\Entities\JsonResponse as SurveyorJsonResponse;
use Laravel\Surveyor\Types\Entities\ResourceResponse as SurveyorResourceResponse;
use Laravel\Surveyor\Types\IntersectionType;
use Laravel\Surveyor\Types\UnionType;

class Response
{
    use AnalyzesRoutes;

    public function __construct(protected Analyzer $analyzer)
    {
        //
    }

    /**
     * @return list<string|JsonResponse|ResourceResponse|JsonApiResponse>
     */
    public function parseResponse(array $action): array
    {
        $result = $this->analyzeRoute($action);

        if (! $result) {
            return [];
        }

        return array_merge(
            $this->getInertiaResponse($result),
            $this->getJsonResponse($result),
            $this->getResourceResponse($result),
            $this->getJsonApiResponse($result),
            $this->getArrayableClassResponse($result),
        );
    }

    protected function getInertiaResponse(MethodResult $result): array
    {
        /** @var InertiaRender[] $responses */
        $responses = $this->filterReturnTypesFor(
            $result,
            fn ($type) => $type instanceof InertiaRender,
        );

        foreach ($responses as $response) {
            InertiaComponents::addComponent($response->view, $response->data);
        }

        return array_map(fn ($response) => $response->view, $responses);
    }

    protected function getJsonResponse(MethodResult $result): array
    {
        /** @var list<ArrayType|ArrayShapeType> $responses */
        $responses = $this->filterReturnTypesFor(
            $result,
            fn ($type) => $type instanceof ArrayType || $type instanceof ArrayShapeType,
        );

        $sent = $this->filterReturnTypesFor(
            $result,
            fn ($type) => $type instanceof SurveyorJsonResponse && ! $type->sentByResource,
        );

        return array_map(
            fn ($type) => new JsonResponse($type instanceof ArrayType && ! $type->isList() && ! $type->hasUnknownKeys() ? $type->value : $type),
            [...$responses, ...array_column($sent, 'data')],
        );
    }

    protected function getResourceResponse(MethodResult $result): array
    {
        /** @var SurveyorResourceResponse[] $responses */
        $responses = $this->filterReturnTypesFor(
            $result,
            fn ($type) => $type instanceof SurveyorResourceResponse,
        );

        return array_map(fn ($response) => new ResourceResponse(
            resourceClass: $response->resourceClass,
            data: $response->data instanceof ArrayType && ! $response->data->hasUnknownKeys() ? $response->data->value : $response->data,
            isCollection: $response->isCollection,
            wrap: $response->wrap,
            additional: $response->additional instanceof ArrayType ? $response->additional->value : [],
        ), $responses);
    }

    protected function getJsonApiResponse(MethodResult $result): array
    {
        /** @var SurveyorJsonApiResourceResponse[] $responses */
        $responses = $this->filterReturnTypesFor(
            $result,
            fn ($type) => $type instanceof SurveyorJsonApiResourceResponse,
        );

        return array_map(fn ($response) => new JsonApiResponse(
            resourceClass: $response->resourceClass,
            attributes: $response->attributes instanceof ArrayType ? $response->attributes->value : [],
            relationships: $response->relationships instanceof ArrayType ? $response->relationships->value : [],
            links: $response->links instanceof ArrayType ? $response->links->value : ($response->links ?? []),
            meta: $response->meta instanceof ArrayType ? $response->meta->value : [],
            isCollection: $response->isCollection,
            additional: $response->additional instanceof ArrayType ? $response->additional->value : [],
        ), $responses);
    }

    protected function getArrayableClassResponse(MethodResult $result): array
    {
        $responses = $this->filterReturnTypesFor(
            $result,
            fn ($type) => get_class($type) === ClassType::class
                && ! is_a($type->resolved(), JsonResource::class, true),
        );

        $resolver = app(ArrayableResolver::class);
        $resolved = [];

        foreach ($responses as $classType) {
            if ($this->isDescribedByName($classType)) {
                $resolved[] = new JsonResponse($classType);

                continue;
            }

            $arrayType = $resolver->resolve($classType);

            if ($arrayType instanceof ArrayType) {
                $resolved[] = new JsonResponse($arrayType->value);
            }
        }

        return $resolved;
    }

    /**
     * A model has a type of its own to point at, and a collection carries its
     * items in its generics.
     */
    protected function isDescribedByName(ClassType $type): bool
    {
        return ! $type->isClassString()
            && (is_a($type->resolved(), Model::class, true) || is_a($type->resolved(), Enumerable::class, true));
    }

    protected function filterReturnTypesFor(MethodResult $result, Closure $filter): array
    {
        $returnType = $result->returnType();
        // The MultiType contract declares no members, so the implementations
        // that actually hold a list of types are named here instead.
        $returnTypes = ($returnType instanceof UnionType || $returnType instanceof IntersectionType)
            ? $returnType->types
            : [$returnType];

        // A resource's own response is told apart by the resource.
        $returnTypes = array_map(
            fn ($type) => $type instanceof SurveyorJsonResponse && $type->sentByResource ? $type->data : $type,
            $returnTypes,
        );

        return array_values(array_filter($returnTypes, $filter));
    }
}
