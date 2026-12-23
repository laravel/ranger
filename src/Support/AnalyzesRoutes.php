<?php

namespace Laravel\Ranger\Support;

use Closure;
use Laravel\Surveyor\Analyzed\MethodResult;
use Laravel\Surveyor\Debug\Debug;
use ReflectionFunction;

trait AnalyzesRoutes
{
    protected function analyzeClosure(Closure $closure): ?MethodResult
    {
        $reflection = new ReflectionFunction($closure);
        $path = $reflection->getFileName();

        if ($path === false || ! is_file($path)) {
            return null;
        }

        $returnType = $this->analyzer->analyze($path)->analyzed()?->closureReturnType($reflection->getStartLine(), $reflection->getEndLine());

        if ($returnType === null) {
            return null;
        }

        $result = new MethodResult('__invoke');
        $result->addReturnType($returnType, $reflection->getStartLine());

        return $result;
    }

    protected function analyzeRoute(array $action): ?MethodResult
    {
        if ($action['uses'] instanceof Closure) {
            return $this->analyzeClosure($action['uses']);
        }

        $uses = @unserialize($action['uses']) ?: $action['uses'];

        if (! is_string($uses)) {
            return null;
        }

        [$controller, $method] = explode('@', $uses);
        $analyzed = $this->analyzer->analyzeClass($controller)->result();

        if (! $analyzed->hasMethod($method)) {
            Debug::log("Method `{$method}` not found in class `{$controller}`");

            return null;
        }

        $result = $analyzed->getMethod($method);

        if (! $result instanceof MethodResult) {
            return null;
        }

        return $result;
    }
}
