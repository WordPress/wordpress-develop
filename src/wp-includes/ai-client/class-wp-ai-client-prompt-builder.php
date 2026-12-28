<?php
/**
 * WP AI Client: WP_AI_Client_Prompt_Builder class
 *
 * @package WordPress
 * @subpackage AI
 * @since 7.0.0
 */

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Builders\PromptBuilder;
use WordPress\AiClient\Files\DTO\File;
use WordPress\AiClient\Files\Enums\FileTypeEnum;
use WordPress\AiClient\Files\Enums\MediaOrientationEnum;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\ProviderRegistry;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Tools\DTO\FunctionDeclaration;
use WordPress\AiClient\Tools\DTO\FunctionResponse;
use WordPress\AiClient\Tools\DTO\WebSearch;
use WordPress\AiClient\Tools\Execution\FunctionCallRound;

/**
 * Fluent builder for constructing AI prompts, returning WP_Error on failure.
 *
 * This class provides a fluent interface for building prompts with various
 * content types and model configurations. It wraps the PHP AI Client SDK's
 * PromptBuilder and adds WordPress-specific behavior including WP_Error
 * handling instead of exceptions, snake_case method naming, and integration
 * with the Abilities API.
 *
 * Only the generating methods will return a WP_Error, to not break the fluent
 * interface. As soon as any exception is caught in a chain of method calls,
 * the returned instance will be in an error state, and all subsequent method
 * calls will be no-ops that just return the same error state instance. Only
 * when a generating method is called, the WP_Error will be returned. The
 * support check methods are the exception to the no-op behavior: they return
 * false rather than the error state instance.
 *
 * @since 7.0.0
 * @since 7.2.0 Now extends the `WP_AI_Client_Builder` base class.
 *
 * @see WP_AI_Client_Builder
 *
 * @phpstan-import-type Prompt from PromptBuilder
 *
 * @method self with_text(string $text) Adds text to the current message.
 * @method self with_file($file, ?string $mimeType = null) Adds a file to the current message.
 * @method self with_function_response(FunctionResponse $functionResponse) Adds a function response to the current message.
 * @method self with_message_parts(MessagePart ...$parts) Adds message parts to the current message.
 * @method self with_history(Message ...$messages) Adds conversation history messages.
 * @method self with_messages(Message ...$messages) Appends messages to the end of the conversation.
 * @method self using_model(ModelInterface $model) Sets the model to use for generation.
 * @method self using_model_preference(...$preferredModels) Sets preferred models to evaluate in order.
 * @method self using_model_config(ModelConfig $config) Sets the model configuration.
 * @method self using_provider(string $providerIdOrClassName) Sets the provider to use for generation.
 * @method self using_system_instruction(string $systemInstruction) Sets the system instruction.
 * @method self using_max_tokens(int $maxTokens) Sets the maximum number of tokens to generate.
 * @method self using_temperature(float $temperature) Sets the temperature for generation.
 * @method self using_top_p(float $topP) Sets the top-p value for generation.
 * @method self using_top_k(int $topK) Sets the top-k value for generation.
 * @method self using_stop_sequences(string ...$stopSequences) Sets stop sequences for generation.
 * @method self using_candidate_count(int $candidateCount) Sets the number of candidates to generate.
 * @method self using_function_declarations(FunctionDeclaration ...$functionDeclarations) Sets the function declarations available to the model.
 * @method self using_presence_penalty(float $presencePenalty) Sets the presence penalty for generation.
 * @method self using_frequency_penalty(float $frequencyPenalty) Sets the frequency penalty for generation.
 * @method self using_web_search(WebSearch $webSearch) Sets the web search configuration.
 * @method self using_request_options(RequestOptions $options) Sets the request options for HTTP transport.
 * @method self using_top_logprobs(?int $topLogprobs = null) Sets the top log probabilities configuration.
 * @method self as_output_mime_type(string $mimeType) Sets the output MIME type.
 * @method self as_output_schema(array<string, mixed> $schema) Sets the output schema.
 * @method self as_output_modalities(ModalityEnum ...$modalities) Sets the output modalities.
 * @method self as_output_file_type(FileTypeEnum $fileType) Sets the output file type.
 * @method self as_output_media_orientation(MediaOrientationEnum $orientation) Sets the output media orientation.
 * @method self as_output_media_aspect_ratio(string $aspectRatio) Sets the output media aspect ratio.
 * @method self as_output_speech_voice(string $voice) Sets the output speech voice.
 * @method self as_json_response(?array<string, mixed> $schema = null) Configures the prompt for JSON response output.
 * @method bool is_supported(?CapabilityEnum $capability = null) Checks if the prompt is supported for the given capability.
 * @method bool is_supported_for_text_generation() Checks if the prompt is supported for text generation.
 * @method bool is_supported_for_image_generation() Checks if the prompt is supported for image generation.
 * @method bool is_supported_for_text_to_speech_conversion() Checks if the prompt is supported for text to speech conversion.
 * @method bool is_supported_for_video_generation() Checks if the prompt is supported for video generation.
 * @method bool is_supported_for_speech_generation() Checks if the prompt is supported for speech generation.
 * @method bool is_supported_for_music_generation() Checks if the prompt is supported for music generation.
 * @method bool is_supported_for_embedding_generation() Checks if the prompt is supported for embedding generation.
 * @method GenerativeAiResult|WP_Error generate_result(?CapabilityEnum $capability = null) Generates a result from the prompt.
 * @method GenerativeAiResult|WP_Error generate_text_result() Generates a text result from the prompt.
 * @method GenerativeAiResult|WP_Error generate_image_result() Generates an image result from the prompt.
 * @method GenerativeAiResult|WP_Error generate_speech_result() Generates a speech result from the prompt.
 * @method GenerativeAiResult|WP_Error convert_text_to_speech_result() Converts text to speech and returns the result.
 * @method GenerativeAiResult|WP_Error generate_video_result() Generates a video result from the prompt.
 * @method string|WP_Error generate_text() Generates text from the prompt.
 * @method list<string>|WP_Error generate_texts(?int $candidateCount = null) Generates multiple text candidates from the prompt.
 * @method File|WP_Error generate_image() Generates an image from the prompt.
 * @method list<File>|WP_Error generate_images(?int $candidateCount = null) Generates multiple images from the prompt.
 * @method File|WP_Error convert_text_to_speech() Converts text to speech.
 * @method list<File>|WP_Error convert_text_to_speeches(?int $candidateCount = null) Converts text to multiple speech outputs.
 * @method File|WP_Error generate_speech() Generates speech from the prompt.
 * @method list<File>|WP_Error generate_speeches(?int $candidateCount = null) Generates multiple speech outputs from the prompt.
 * @method File|WP_Error generate_video() Generates a video from the prompt.
 * @method list<File>|WP_Error generate_videos(?int $candidateCount = null) Generates multiple videos from the prompt.
 */
class WP_AI_Client_Prompt_Builder extends WP_AI_Client_Builder {

	/**
	 * List of methods that generate a result from the prompt.
	 *
	 * Structured as a map for faster lookups.
	 *
	 * @since 7.0.0
	 * @var array<string, bool>
	 */
	private static array $generating_methods = array(
		'generate_result'               => true,
		'generate_text_result'          => true,
		'generate_image_result'         => true,
		'generate_speech_result'        => true,
		'convert_text_to_speech_result' => true,
		'generate_video_result'         => true,
		'generate_text'                 => true,
		'generate_texts'                => true,
		'generate_image'                => true,
		'generate_images'               => true,
		'convert_text_to_speech'        => true,
		'convert_text_to_speeches'      => true,
		'generate_speech'               => true,
		'generate_speeches'             => true,
		'generate_video'                => true,
		'generate_videos'               => true,
	);

	/**
	 * Options for automatic ability resolution, or null when it is disabled.
	 *
	 * @since 7.3.0
	 * @var array{max_iterations: int}|null
	 */
	private ?array $ability_resolution_options = null;

	/**
	 * Names of the abilities exposed to the model as function declarations.
	 *
	 * Null until function declarations are set on the builder.
	 *
	 * @since 7.3.0
	 * @var string[]|null
	 */
	private ?array $declared_ability_names = null;

	/**
	 * List of methods that check whether the prompt is supported.
	 *
	 * Structured as a map for faster lookups.
	 *
	 * @since 7.0.0
	 * @var array<string, bool>
	 */
	private static array $support_check_methods = array(
		'is_supported'                               => true,
		'is_supported_for_text_generation'           => true,
		'is_supported_for_image_generation'          => true,
		'is_supported_for_text_to_speech_conversion' => true,
		'is_supported_for_video_generation'          => true,
		'is_supported_for_speech_generation'         => true,
		'is_supported_for_music_generation'          => true,
		'is_supported_for_embedding_generation'      => true,
	);

	/**
	 * Registers WordPress abilities as function declarations for the AI model.
	 *
	 * Converts each WP_Ability to a FunctionDeclaration using the wpab__ prefix
	 * naming convention and passes them to the underlying prompt builder.
	 *
	 * @since 7.0.0
	 *
	 * @param WP_Ability|string ...$abilities The abilities to register, either as WP_Ability objects or ability name strings.
	 * @return self The current instance for method chaining.
	 */
	public function using_abilities( ...$abilities ): self {
		$declarations = array();

		foreach ( $abilities as $ability ) {
			if ( is_string( $ability ) ) {
				$ability_name = $ability;
				$ability      = wp_get_ability( $ability );
				if ( ! $ability ) {
					_doing_it_wrong(
						__METHOD__,
						sprintf(
							/* translators: %s: string value of the ability name. */
							__( 'The ability %s was not found.' ),
							'<code>' . esc_html( $ability_name ) . '</code>'
						),
						'7.0.0'
					);
					continue;
				}
			}

			// This is only here as a sanity check, the method signature should ensure this already.
			if ( ! $ability instanceof WP_Ability ) {
				continue;
			}

			$function_name = WP_AI_Client_Ability_Function_Resolver::ability_name_to_function_name( $ability->get_name() );
			$input_schema  = wp_prepare_json_schema_for_client( $ability->get_input_schema() );

			$declarations[] = new FunctionDeclaration(
				$function_name,
				$ability->get_description(),
				! empty( $input_schema ) ? $input_schema : null
			);
		}

		if ( ! empty( $declarations ) ) {
			return $this->using_function_declarations( ...$declarations );
		}

		return $this;
	}

	/**
	 * Enables automatic resolution of ability function calls.
	 *
	 * When enabled, the text generation methods run a resolution loop instead of
	 * a single request. Each round executes the ability calls requested by the
	 * model, appends the model response and the results to the conversation,
	 * and requests a follow-up response. The loop ends when the model responds
	 * without function calls, when it requests a function that is not an
	 * ability, or when the maximum number of rounds is reached.
	 *
	 * Only abilities exposed to the model with {@see self::using_abilities()} or
	 * as function declarations can run. Resolution follows the first response
	 * candidate and supports the generate_text_result() and generate_text()
	 * methods. The `ability_resolution` key of the additional data of the final
	 * result holds the number of rounds, the reason the loop stopped, and the
	 * ability calls that ran.
	 *
	 * @since 7.3.0
	 *
	 * @param array $options {
	 *     Optional. Options controlling the resolution loop.
	 *
	 *     @type int $max_iterations Maximum number of resolution rounds. Each round executes
	 *                               the ability calls from one model response and requests a
	 *                               follow-up response. Default 5.
	 * }
	 * @return self The current instance for method chaining.
	 */
	public function using_ability_resolution( array $options = array() ): self {
		$options = wp_parse_args(
			$options,
			array(
				'max_iterations' => 5,
			)
		);

		if ( ! is_int( $options['max_iterations'] ) || $options['max_iterations'] < 1 ) {
			_doing_it_wrong(
				__METHOD__,
				sprintf(
					/* translators: %s: max_iterations */
					__( 'The %s option must be a positive integer.' ),
					'<code>max_iterations</code>'
				),
				'7.3.0'
			);
			$options['max_iterations'] = 5;
		}

		$this->ability_resolution_options = array(
			'max_iterations' => $options['max_iterations'],
		);

		return $this;
	}

	/**
	 * Proxies snake_case method calls to the PHP AI Client prompt builder.
	 *
	 * Also keeps track of the abilities exposed to the model as function
	 * declarations. When automatic ability resolution is enabled, the supported
	 * text generation methods run the resolution loop instead of a single request.
	 *
	 * @since 7.3.0
	 *
	 * @param string            $name      The method name in snake_case.
	 * @param array<int, mixed> $arguments The method arguments.
	 * @return mixed The result of the method call.
	 */
	public function __call( string $name, array $arguments ) {
		if ( 'using_function_declarations' === $name ) {
			$this->declared_ability_names = $this->get_ability_names( $arguments );
		} elseif ( null === $this->declared_ability_names && isset( $arguments[0] ) ) {
			// A model configuration only adds function declarations when the builder has none yet.
			$config = null;
			if ( 'using_model_config' === $name && $arguments[0] instanceof ModelConfig ) {
				$config = $arguments[0];
			} elseif ( 'using_model' === $name && $arguments[0] instanceof ModelInterface ) {
				$config = $arguments[0]->getConfig();
			}

			if ( null !== $config && null !== $config->getFunctionDeclarations() ) {
				$this->declared_ability_names = $this->get_ability_names( $config->getFunctionDeclarations() );
			}
		}

		if ( null !== $this->ability_resolution_options && isset( self::$generating_methods[ $name ] ) ) {
			if ( 'generate_text_result' === $name || 'generate_text' === $name ) {
				return $this->generate_with_ability_resolution( $name, $this->ability_resolution_options );
			}

			_doing_it_wrong(
				__METHOD__,
				sprintf(
					/* translators: 1: generate_text_result(), 2: generate_text(), 3: The method that was called. */
					__( 'Automatic ability resolution supports only the %1$s and %2$s methods. The %3$s method runs without it.' ),
					'<code>generate_text_result()</code>',
					'<code>generate_text()</code>',
					'<code>' . esc_html( $name ) . '()</code>'
				),
				'7.3.0'
			);
		}

		return parent::__call( $name, $arguments );
	}

	/**
	 * Generates a text result while automatically resolving ability function calls.
	 *
	 * Each round answers the ability calls of the latest model response with
	 * `FunctionCallRound`, appends them to the conversation with `with_messages()`,
	 * and sends a follow-up request.
	 *
	 * @since 7.3.0
	 *
	 * @param string                      $method  Either 'generate_text_result' or 'generate_text'.
	 * @param array{max_iterations: int} $options The ability resolution options.
	 * @return GenerativeAiResult|string|WP_Error The final result, the final text, or a WP_Error on failure.
	 */
	private function generate_with_ability_resolution( string $method, array $options ) {
		$ability_names = $this->declared_ability_names ?? array();
		if ( empty( $ability_names ) ) {
			_doing_it_wrong(
				__METHOD__,
				sprintf(
					/* translators: 1: using_ability_resolution(), 2: using_abilities() */
					__( '%1$s requires abilities added with %2$s.' ),
					'<code>using_ability_resolution()</code>',
					'<code>using_abilities()</code>'
				),
				'7.3.0'
			);
		}

		$result = $this->generate_round_result();
		if ( $result instanceof WP_Error ) {
			return $result;
		}

		$resolver       = new WP_AI_Client_Ability_Function_Resolver( ...$ability_names );
		$usage          = $result->getTokenUsage();
		$rounds         = 0;
		$resolved_calls = array();

		while ( true ) {
			$round = new FunctionCallRound( $result->toMessage() );

			if ( ! $round->hasFunctionCalls() ) {
				$stop_reason = 'completed';
				break;
			}

			if ( array() !== $round->getUnresolvableCalls( $resolver ) ) {
				// The response requests functions that are not abilities. Hand them back to the caller.
				$stop_reason = 'unresolved_function_calls';
				break;
			}

			if ( $rounds >= $options['max_iterations'] ) {
				$stop_reason = 'max_iterations';
				break;
			}

			// No ability may run once AI is disabled or the prompt is prevented.
			$prevented = $this->get_prevented_error();
			if ( null !== $prevented ) {
				return $prevented;
			}

			parent::__call( 'with_messages', array_merge( $round->getModelMessages(), $round->resolve( $resolver ) ) );

			foreach ( $round->getFunctionCalls() as $call ) {
				$ability_name = WP_AI_Client_Ability_Function_Resolver::function_name_to_ability_name( (string) $call->getName() );

				// Only list the calls that ran an ability, not the ones answered with an error up front.
				if ( in_array( $ability_name, $ability_names, true ) && wp_has_ability( $ability_name ) ) {
					$resolved_calls[] = array(
						'id'      => $call->getId(),
						'ability' => $ability_name,
					);
				}
			}
			++$rounds;

			$result = $this->generate_round_result();
			if ( $result instanceof WP_Error ) {
				return $result;
			}

			$usage = $this->add_token_usage( $usage, $result->getTokenUsage() );
		}

		$additional_data                       = $result->getAdditionalData();
		$additional_data['ability_resolution'] = array(
			'rounds'         => $rounds,
			'stop_reason'    => $stop_reason,
			'resolved_calls' => $resolved_calls,
		);

		$result = new GenerativeAiResult(
			$result->getId(),
			$result->getCandidates(),
			$usage,
			$result->getProviderMetadata(),
			$result->getModelMetadata(),
			$additional_data
		);

		if ( 'generate_text_result' === $method ) {
			return $result;
		}

		if ( 'completed' !== $stop_reason ) {
			return new WP_Error(
				'ability_resolution_incomplete',
				__( 'The model did not produce a final answer within the ability resolution limits.' ),
				array(
					'status'      => 500,
					'stop_reason' => $stop_reason,
					'rounds'      => $rounds,
				)
			);
		}

		return $this->get_result_text( $result );
	}

	/**
	 * Generates a text result for the conversation so far.
	 *
	 * The request goes through the regular method proxy, so the support check,
	 * the `wp_ai_client_prevent_prompt` filter, and the lifecycle events apply
	 * to every round.
	 *
	 * @since 7.3.0
	 *
	 * @return GenerativeAiResult|WP_Error The result, or a WP_Error on failure.
	 */
	private function generate_round_result() {
		$result = parent::__call( 'generate_text_result', array() );
		if ( $result instanceof GenerativeAiResult || $result instanceof WP_Error ) {
			return $result;
		}

		// The method proxy returns either of the above, so this is not expected to happen.
		return $this->throwable_to_wp_error( new UnexpectedValueException( 'Unexpected text generation result.' ) );
	}

	/**
	 * Retrieves the text of a result.
	 *
	 * @since 7.3.0
	 *
	 * @param GenerativeAiResult $result The result.
	 * @return string|WP_Error The text, or a WP_Error if the result has no text.
	 */
	private function get_result_text( GenerativeAiResult $result ) {
		try {
			return $result->toText();
		} catch ( Throwable $e ) {
			return $this->throwable_to_wp_error( $e );
		}
	}

	/**
	 * Retrieves the names of the abilities from a list of function declarations.
	 *
	 * @since 7.3.0
	 *
	 * @param array<int, mixed> $declarations The function declarations.
	 * @return string[] The ability names.
	 */
	private function get_ability_names( array $declarations ): array {
		$ability_names = array();
		foreach ( $declarations as $declaration ) {
			if ( $declaration instanceof FunctionDeclaration && WP_AI_Client_Ability_Function_Resolver::is_ability_function_name( $declaration->getName() ) ) {
				$ability_names[] = WP_AI_Client_Ability_Function_Resolver::function_name_to_ability_name( $declaration->getName() );
			}
		}

		return $ability_names;
	}

	/**
	 * Adds up the token usage of two requests.
	 *
	 * @since 7.3.0
	 *
	 * @param TokenUsage $total    The running total.
	 * @param TokenUsage $addition The usage to add.
	 * @return TokenUsage The combined token usage.
	 */
	private function add_token_usage( TokenUsage $total, TokenUsage $addition ): TokenUsage {
		$thought_tokens = null;
		if ( null !== $total->getThoughtTokens() || null !== $addition->getThoughtTokens() ) {
			$thought_tokens = (int) $total->getThoughtTokens() + (int) $addition->getThoughtTokens();
		}

		return new TokenUsage(
			$total->getPromptTokens() + $addition->getPromptTokens(),
			$total->getCompletionTokens() + $addition->getCompletionTokens(),
			$total->getTotalTokens() + $addition->getTotalTokens(),
			$thought_tokens
		);
	}

	/**
	 * Creates the wrapped prompt builder instance from the PHP AI Client SDK.
	 *
	 * @since 7.2.0
	 *
	 * @param ProviderRegistry $registry The provider registry for finding suitable models.
	 * @param Prompt           $prompt   Initial prompt content, or null.
	 *                                   A string for simple text prompts,
	 *                                   a MessagePart or Message object for
	 *                                   structured content, an array for a
	 *                                   message array shape, or a list of
	 *                                   parts or messages for multi-turn
	 *                                   conversations.
	 * @return PromptBuilder The SDK prompt builder instance.
	 */
	protected function create_sdk_builder( ProviderRegistry $registry, $prompt ): object {
		return new PromptBuilder( $registry, $prompt, AiClient::getEventDispatcher() );
	}

	/**
	 * Retrieves the prefix used for WP_Error codes created by this builder.
	 *
	 * @since 7.2.0
	 *
	 * @return string The error code prefix.
	 */
	protected function get_error_code_prefix(): string {
		return 'prompt';
	}

	/**
	 * Retrieves the error message to use when the prompt is prevented by a filter.
	 *
	 * @since 7.2.0
	 *
	 * @return string The translated error message.
	 */
	protected function get_prevented_error_message(): string {
		return __( 'Prompt execution was prevented by a filter.' );
	}

	/**
	 * Checks whether the prompt is prevented by the `wp_ai_client_prevent_prompt` filter.
	 *
	 * @since 7.2.0
	 *
	 * @return bool Whether the prompt is prevented.
	 */
	protected function is_prevented_by_filter(): bool {
		/**
		 * Filters whether to prevent the prompt from being executed.
		 *
		 * @since 7.0.0
		 *
		 * @param bool                        $prevent Whether to prevent the prompt. Default false.
		 * @param WP_AI_Client_Prompt_Builder $builder A clone of the prompt builder instance (read-only).
		 */
		return (bool) apply_filters( 'wp_ai_client_prevent_prompt', false, clone $this );
	}

	/**
	 * Retrieves the methods that generate a result from the prompt.
	 *
	 * @since 7.2.0
	 *
	 * @return array<string, bool> The generating methods map.
	 */
	protected function get_generating_methods(): array {
		return self::$generating_methods;
	}

	/**
	 * Retrieves the methods that check whether the prompt is supported.
	 *
	 * @since 7.2.0
	 *
	 * @return array<string, bool> The support check methods map.
	 */
	protected function get_support_check_methods(): array {
		return self::$support_check_methods;
	}
}
