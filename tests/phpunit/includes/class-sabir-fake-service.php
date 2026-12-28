<?php
/**
 * A translation service for the tests, connected to core's AI client as a real provider plugin is, but answering from
 * a callback: no request leaves the test. Everything between Windrose Sabir and the provider is core's own code.
 *
 * @package Windrose\Sabir
 */

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\AbstractProvider;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;

/**
 * The service: what it was asked, and what it answers.
 */
final class Sabir_Fake_Service extends AbstractProvider {

	public const ID   = 'sabir-test';
	public const NAME = 'Testlator';

	/** Whether the site has a key for it. */
	public static bool $connected = false;

	/** @var list<array{texts: array<string, string>, config: ModelConfig}> Requests. */
	public static array $asked = array();

	/** @var (callable(array<string, string>): string)|null The answer to a request (null: "FR " before each text). */
	public static $answer = null;

	/** Connects the service, with nothing asked yet. */
	public static function connect( bool $connected = true ): void {
		$registry = AiClient::defaultRegistry();
		if ( ! $registry->hasProvider( self::ID ) ) {
			$registry->registerProvider( self::class );
		}
		self::$connected = $connected;
		self::$asked     = array();
		self::$answer    = null;
	}

	/** @return list<string> Every text sent, in order. */
	public static function sent(): array {
		return array_merge( ...array_map( static fn( array $request ): array => array_values( $request['texts'] ), self::$asked ) );
	}

	protected static function createProviderMetadata(): ProviderMetadata {
		return new ProviderMetadata( self::ID, self::NAME, ProviderTypeEnum::cloud() );
	}

	protected static function createProviderAvailability(): ProviderAvailabilityInterface {
		return new class() implements ProviderAvailabilityInterface {
			public function isConfigured(): bool {
				return Sabir_Fake_Service::$connected;
			}
		};
	}

	protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new class() implements ModelMetadataDirectoryInterface {
			public function listModelMetadata(): array {
				// As the current models of real providers: no temperature, top-p or top-k.
				return array(
					new ModelMetadata(
						'testlator-1',
						'Testlator 1',
						array( CapabilityEnum::textGeneration() ),
						array(
							new SupportedOption( OptionEnum::systemInstruction() ),
							new SupportedOption( OptionEnum::outputMimeType(), array( 'text/plain', 'application/json' ) ),
							new SupportedOption( OptionEnum::outputSchema() ),
							new SupportedOption( OptionEnum::inputModalities(), array( array( ModalityEnum::text() ) ) ),
							new SupportedOption( OptionEnum::outputModalities(), array( array( ModalityEnum::text() ) ) ),
						)
					),
				);
			}

			public function hasModelMetadata( string $id ): bool {
				return 'testlator-1' === $id;
			}

			public function getModelMetadata( string $id ): ModelMetadata {
				return $this->listModelMetadata()[0];
			}
		};
	}

	protected static function createModel( ModelMetadata $model, ProviderMetadata $provider ): ModelInterface {
		return new class( $model, $provider ) implements TextGenerationModelInterface, ModelInterface {
			private ModelConfig $config;

			public function __construct( private ModelMetadata $model, private ProviderMetadata $provider ) {
				$this->config = new ModelConfig();
			}

			public function metadata(): ModelMetadata {
				return $this->model;
			}

			public function providerMetadata(): ProviderMetadata {
				return $this->provider;
			}

			public function setConfig( ModelConfig $config ): void {
				$this->config = $config;
			}

			public function getConfig(): ModelConfig {
				return $this->config;
			}

			public function generateTextResult( array $prompt ): GenerativeAiResult {
				$texts                       = (array) json_decode( (string) $prompt[0]->getParts()[0]->getText(), true );
				Sabir_Fake_Service::$asked[] = array(
					'texts'  => $texts,
					'config' => $this->config,
				);
				$answer                      = null === Sabir_Fake_Service::$answer
					? (string) wp_json_encode( array_map( static fn( string $text ): string => 'FR ' . $text, $texts ) )
					: ( Sabir_Fake_Service::$answer )( $texts );
				return new GenerativeAiResult(
					'test',
					array( new Candidate( new ModelMessage( array( new MessagePart( $answer ) ) ), FinishReasonEnum::stop() ) ),
					new TokenUsage( 1, 1, 2 ),
					$this->provider,
					$this->model
				);
			}
		};
	}
}
