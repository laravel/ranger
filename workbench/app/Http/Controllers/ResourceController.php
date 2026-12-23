<?php

namespace App\Http\Controllers;

use App\Http\Resources\TaggedUserResource;
use App\Http\Resources\UserJsonApiResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\CheckoutSummary;
use Illuminate\Http\Resources\Json\JsonResource;

class ResourceController
{
    public function show(User $user): UserResource
    {
        return new UserResource($user);
    }

    public function index()
    {
        return UserResource::collection(User::all());
    }

    public function showAsBase(User $user): JsonResource
    {
        return new UserResource($user);
    }

    public function jsonApi(User $user): UserJsonApiResource
    {
        return new UserJsonApiResource($user);
    }

    public function tagged(User $user): TaggedUserResource
    {
        return new TaggedUserResource($user, ['team' => 'Analytics']);
    }

    public function summary(): CheckoutSummary
    {
        return new CheckoutSummary(100, 'USD');
    }

    public function plain(): \stdClass
    {
        return new \stdClass;
    }
}
