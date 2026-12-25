<?php

declare (strict_types=1);
namespace WordPress\AiClient\Tools\Execution;

use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WordPress\AiClient\Tools\Contracts\FunctionCallResolverInterface;
use WordPress\AiClient\Tools\DTO\FunctionCall;
use WordPress\AiClient\Tools\DTO\FunctionResponse;
/**
 * Answers the function calls of one model turn.
 *
 * A round takes the model messages of one turn and turns their function calls
 * into function response messages with a resolver. It does not send requests.
 * The caller appends the model messages and the responses to the conversation,
 * for example with {@see \WordPress\AiClient\Builders\PromptBuilder::withMessages()},
 * and decides whether to send another request.
 *
 * @since n.e.x.t
 */
final class FunctionCallRound
{
    /**
     * @var list<Message> The model messages of the turn.
     */
    private array $modelMessages;
    /**
     * Constructor.
     *
     * @since n.e.x.t
     *
     * @param Message ...$modelMessages The model messages of one turn, usually one.
     *
     * @throws InvalidArgumentException If a message does not have the model role.
     */
    public function __construct(Message ...$modelMessages)
    {
        foreach ($modelMessages as $message) {
            if (!$message->getRole()->isModel()) {
                throw new InvalidArgumentException('A function call round only accepts model messages.');
            }
        }
        $this->modelMessages = $modelMessages;
    }
    /**
     * Gets the model messages of the turn.
     *
     * @since n.e.x.t
     *
     * @return list<Message> The model messages.
     */
    public function getModelMessages(): array
    {
        return $this->modelMessages;
    }
    /**
     * Gets the function calls of all model messages, in order.
     *
     * @since n.e.x.t
     *
     * @return list<FunctionCall> The function calls.
     */
    public function getFunctionCalls(): array
    {
        $calls = [];
        foreach ($this->modelMessages as $message) {
            $calls = array_merge($calls, $this->getMessageFunctionCalls($message));
        }
        return $calls;
    }
    /**
     * Checks whether the turn has any function calls.
     *
     * @since n.e.x.t
     *
     * @return bool True if the turn has function calls.
     */
    public function hasFunctionCalls(): bool
    {
        return $this->getFunctionCalls() !== [];
    }
    /**
     * Gets the function calls that the resolver cannot resolve.
     *
     * Calls without a name are always included. No call is executed.
     *
     * @since n.e.x.t
     *
     * @param FunctionCallResolverInterface $resolver The resolver to check with.
     * @return list<FunctionCall> The function calls that cannot be resolved.
     */
    public function getUnresolvableCalls(FunctionCallResolverInterface $resolver): array
    {
        $calls = [];
        foreach ($this->getFunctionCalls() as $call) {
            if (trim($call->getName() ?? '') === '' || !$resolver->canResolve($call)) {
                $calls[] = $call;
            }
        }
        return $calls;
    }
    /**
     * Resolves all function calls of the turn.
     *
     * All calls are checked before any is executed. The result has one user
     * message with the function responses for each model message that has
     * function calls, in the same order. It is empty when there are no calls.
     *
     * @since n.e.x.t
     *
     * @param FunctionCallResolverInterface $resolver The resolver to execute the calls with.
     * @return list<Message> The function response messages.
     *
     * @throws InvalidArgumentException If a call cannot be resolved, or a response does not match its call.
     */
    public function resolve(FunctionCallResolverInterface $resolver): array
    {
        if ($this->getUnresolvableCalls($resolver) !== []) {
            throw new InvalidArgumentException('The resolver cannot resolve every function call. Check getUnresolvableCalls() first.');
        }
        $responseMessages = [];
        foreach ($this->modelMessages as $message) {
            $parts = [];
            foreach ($this->getMessageFunctionCalls($message) as $call) {
                $response = $resolver->resolve($call);
                $this->validateResponse($call, $response);
                $parts[] = new MessagePart($response);
            }
            if ($parts !== []) {
                $responseMessages[] = new UserMessage($parts);
            }
        }
        return $responseMessages;
    }
    /**
     * Gets the function calls of one message.
     *
     * @since n.e.x.t
     *
     * @param Message $message The model message.
     * @return list<FunctionCall> The function calls.
     */
    private function getMessageFunctionCalls(Message $message): array
    {
        $calls = [];
        foreach ($message->getParts() as $part) {
            $call = $part->getFunctionCall();
            if ($call !== null) {
                $calls[] = $call;
            }
        }
        return $calls;
    }
    /**
     * Checks that a response identifies the call it answers.
     *
     * @since n.e.x.t
     *
     * @param FunctionCall $call The requested call.
     * @param FunctionResponse $response The resolver response.
     * @return void
     *
     * @throws InvalidArgumentException If the response does not match the call.
     */
    private function validateResponse(FunctionCall $call, FunctionResponse $response): void
    {
        if ($call->getId() !== null && $response->getId() !== $call->getId() || $call->getId() === null && $response->getName() !== $call->getName() || $response->getName() !== null && $response->getName() !== $call->getName()) {
            throw new InvalidArgumentException('The function response does not match the requested call.');
        }
    }
}
