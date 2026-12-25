<?php

declare (strict_types=1);
namespace WordPress\AiClient\Tools\Contracts;

use WordPress\AiClient\Tools\DTO\FunctionCall;
use WordPress\AiClient\Tools\DTO\FunctionResponse;
/**
 * Interface for resolving function calls requested by a model.
 *
 * A function call resolver executes the function calls that a model requests
 * and returns the results as function responses.
 * {@see \WordPress\AiClient\Tools\Execution\FunctionCallRound} uses it to
 * answer all function calls of one model turn.
 *
 * @since n.e.x.t
 */
interface FunctionCallResolverInterface
{
    /**
     * Checks whether the given function call can be resolved.
     *
     * This method must not have side effects. All function calls of a turn are
     * checked before any of them is executed, and a call may be checked more
     * than once.
     *
     * @since n.e.x.t
     *
     * @param FunctionCall $functionCall The function call to check.
     * @return bool True if the function call can be resolved.
     */
    public function canResolve(FunctionCall $functionCall): bool;
    /**
     * Resolves the given function call by executing it.
     *
     * Only called for function calls that {@see self::canResolve()} reported
     * as resolvable. Execution errors should be encoded in the returned
     * function response, so the model can react to them, rather than thrown.
     * The response must keep the call ID when present. For calls without an
     * ID, it must keep the name. Any response name must match the call name.
     *
     * Exceptions pass to the caller. Calls that already ran in the same turn
     * are not rolled back.
     *
     * @since n.e.x.t
     *
     * @param FunctionCall $functionCall The function call to resolve.
     * @return FunctionResponse The response for the function call.
     */
    public function resolve(FunctionCall $functionCall): FunctionResponse;
}
