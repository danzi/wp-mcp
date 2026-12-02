<?php
declare(strict_types=1);

namespace EasyMCP\ImageStudio\Infrastructure;

use EasyMCP\ImageStudio\Ability\RegisterAbilities;
use EasyMCP\ImageStudio\Admin\StudioPage;
use EasyMCP\ImageStudio\Application\Interactor\ApplyLibraryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\DeleteHistoryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\GenerateImageInteractor;
use EasyMCP\ImageStudio\Application\Interactor\GetCatalogInteractor;
use EasyMCP\ImageStudio\Application\Interactor\GetSettingsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\DeleteCaptionFontInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ListCaptionFontsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ListHistoryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\ListLibraryInteractor;
use EasyMCP\ImageStudio\Application\Interactor\PrepareMediaInteractor;
use EasyMCP\ImageStudio\Application\Interactor\SaveMediaInteractor;
use EasyMCP\ImageStudio\Application\Interactor\SaveSettingsInteractor;
use EasyMCP\ImageStudio\Application\Interactor\SearchImagesInteractor;
use EasyMCP\ImageStudio\Application\Interactor\TestConnectionInteractor;
use EasyMCP\ImageStudio\Application\Interactor\UploadCaptionFontInteractor;
use EasyMCP\ImageStudio\Application\Interactor\UploadMediaInteractor;
use EasyMCP\ImageStudio\Domain\Catalog\ServiceCatalog;
use EasyMCP\ImageStudio\Domain\Logger\LoggerInterface;
use EasyMCP\ImageStudio\Domain\Repository\HistoryRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\HttpClientInterface;
use EasyMCP\ImageStudio\Domain\Repository\MediaRepositoryInterface;
use EasyMCP\ImageStudio\Domain\Repository\SettingsRepositoryInterface;
use EasyMCP\ImageStudio\Infrastructure\Http\WpHttpClient;
use EasyMCP\ImageStudio\Infrastructure\Image\CaptionFontStore;
use EasyMCP\ImageStudio\Infrastructure\Image\GdPixelPipeline;
use EasyMCP\ImageStudio\Infrastructure\Image\ImagickPixelPipeline;
use EasyMCP\ImageStudio\Infrastructure\Image\PixelPipelineFactory;
use EasyMCP\ImageStudio\Infrastructure\Logger\WpLogger;
use EasyMCP\ImageStudio\Infrastructure\Repository\WpHistoryRepository;
use EasyMCP\ImageStudio\Infrastructure\Repository\WpMediaRepository;
use EasyMCP\ImageStudio\Infrastructure\Repository\WpSettingsRepository;
use EasyMCP\ImageStudio\Infrastructure\Rest\RegisterRest;
use EasyMCP\ImageStudio\Infrastructure\Service\GenerateServiceFactory;
use EasyMCP\ImageStudio\Infrastructure\Service\GrokGenerateService;
use EasyMCP\ImageStudio\Infrastructure\Service\OpenAiGenerateService;
use EasyMCP\ImageStudio\Infrastructure\Service\ReplicateGenerateService;
use EasyMCP\ImageStudio\Infrastructure\Service\PickServiceFactory;
use EasyMCP\ImageStudio\Infrastructure\Service\UnsplashPickService;
use EasyMCP\ImageStudio\Infrastructure\Service\WikimediaPickService;
use EasyMCP\ImageStudio\Infrastructure\Media\AttachmentCacheBust;
use EasyMCP\ImageStudio\Infrastructure\Upload\HandleUploadFilter;

final class Container {

	/** @var array<string, object> */
	private array $services = [];

	public function boot(): void {
		$this->services[ LoggerInterface::class ]             = new WpLogger();
		$this->services[ ServiceCatalog::class ]              = new ServiceCatalog();
		$this->services[ HttpClientInterface::class ]         = new WpHttpClient();
		$this->services[ SettingsRepositoryInterface::class ] = new WpSettingsRepository( $this->get( ServiceCatalog::class ) );
		$this->services[ HistoryRepositoryInterface::class ]  = new WpHistoryRepository( $this->get( SettingsRepositoryInterface::class ) );
		$this->services[ MediaRepositoryInterface::class ]    = new WpMediaRepository();
		$this->services[ CaptionFontStore::class ]            = new CaptionFontStore();
		$this->services[ PixelPipelineFactory::class ]        = new PixelPipelineFactory(
			new ImagickPixelPipeline(),
			new GdPixelPipeline()
		);
		$this->services[ PrepareMediaInteractor::class ]      = new PrepareMediaInteractor(
			$this->get( SettingsRepositoryInterface::class ),
			$this->get( PixelPipelineFactory::class ),
			$this->get( LoggerInterface::class )
		);

		$wiki = new WikimediaPickService( $this->get( HttpClientInterface::class ), $this->get( LoggerInterface::class ) );
		$uns  = new UnsplashPickService(
			$this->get( HttpClientInterface::class ),
			$this->get( SettingsRepositoryInterface::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ PickServiceFactory::class ] = new PickServiceFactory(
			[
				'wikimedia' => $wiki,
				'unsplash'  => $uns,
			]
		);

		$openai = new OpenAiGenerateService(
			$this->get( HttpClientInterface::class ),
			$this->get( SettingsRepositoryInterface::class ),
			$this->get( ServiceCatalog::class ),
			$this->get( LoggerInterface::class )
		);
		$grok = new GrokGenerateService(
			$this->get( HttpClientInterface::class ),
			$this->get( SettingsRepositoryInterface::class ),
			$this->get( ServiceCatalog::class ),
			$this->get( LoggerInterface::class )
		);
		$replicate = new ReplicateGenerateService(
			$this->get( HttpClientInterface::class ),
			$this->get( SettingsRepositoryInterface::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ ReplicateGenerateService::class ] = $replicate;
		$this->services[ GenerateServiceFactory::class ] = new GenerateServiceFactory(
			[
				'openai'    => $openai,
				'grok'      => $grok,
				'replicate' => $replicate,
			]
		);
		$this->services[ TestConnectionInteractor::class ] = new TestConnectionInteractor(
			$replicate,
			$this->get( LoggerInterface::class )
		);

		$this->services[ GetCatalogInteractor::class ] = new GetCatalogInteractor(
			$this->get( ServiceCatalog::class ),
			$this->get( SettingsRepositoryInterface::class ),
			$this->get( HistoryRepositoryInterface::class ),
			$this->get( CaptionFontStore::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ ListCaptionFontsInteractor::class ] = new ListCaptionFontsInteractor(
			$this->get( CaptionFontStore::class )
		);
		$this->services[ UploadCaptionFontInteractor::class ] = new UploadCaptionFontInteractor(
			$this->get( CaptionFontStore::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ DeleteCaptionFontInteractor::class ] = new DeleteCaptionFontInteractor(
			$this->get( CaptionFontStore::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ GetSettingsInteractor::class ] = new GetSettingsInteractor(
			$this->get( SettingsRepositoryInterface::class )
		);
		$this->services[ SaveSettingsInteractor::class ] = new SaveSettingsInteractor(
			$this->get( SettingsRepositoryInterface::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ ListHistoryInteractor::class ] = new ListHistoryInteractor(
			$this->get( HistoryRepositoryInterface::class )
		);
		$this->services[ DeleteHistoryInteractor::class ] = new DeleteHistoryInteractor(
			$this->get( HistoryRepositoryInterface::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ SearchImagesInteractor::class ] = new SearchImagesInteractor(
			$this->get( PickServiceFactory::class ),
			$this->get( SettingsRepositoryInterface::class ),
			$this->get( HistoryRepositoryInterface::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ GenerateImageInteractor::class ] = new GenerateImageInteractor(
			$this->get( GenerateServiceFactory::class ),
			$this->get( SettingsRepositoryInterface::class ),
			$this->get( HistoryRepositoryInterface::class ),
			$this->get( MediaRepositoryInterface::class ),
			$this->get( PrepareMediaInteractor::class ),
			$this->get( ServiceCatalog::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ SaveMediaInteractor::class ] = new SaveMediaInteractor(
			$this->get( MediaRepositoryInterface::class ),
			$this->get( HistoryRepositoryInterface::class ),
			$this->get( HttpClientInterface::class ),
			$this->get( PrepareMediaInteractor::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ UploadMediaInteractor::class ] = new UploadMediaInteractor(
			$this->get( MediaRepositoryInterface::class ),
			$this->get( HistoryRepositoryInterface::class ),
			$this->get( PrepareMediaInteractor::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ ListLibraryInteractor::class ] = new ListLibraryInteractor(
			$this->get( MediaRepositoryInterface::class ),
			$this->get( LoggerInterface::class )
		);
		$this->services[ ApplyLibraryInteractor::class ] = new ApplyLibraryInteractor(
			$this->get( MediaRepositoryInterface::class ),
			$this->get( HistoryRepositoryInterface::class ),
			$this->get( PrepareMediaInteractor::class ),
			$this->get( LoggerInterface::class )
		);

		$abilities = new RegisterAbilities(
			$this->get( GetCatalogInteractor::class ),
			$this->get( SearchImagesInteractor::class ),
			$this->get( GenerateImageInteractor::class ),
			$this->get( SaveMediaInteractor::class ),
			$this->get( ListHistoryInteractor::class ),
			$this->get( UploadMediaInteractor::class ),
			$this->get( ListLibraryInteractor::class ),
			$this->get( ApplyLibraryInteractor::class ),
			$this->get( DeleteHistoryInteractor::class ),
			$this->get( LoggerInterface::class )
		);
		add_action( 'wp_abilities_api_categories_init', [ $abilities, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ $abilities, 'register' ] );

		$rest = new RegisterRest(
			$this->get( GetCatalogInteractor::class ),
			$this->get( GetSettingsInteractor::class ),
			$this->get( SaveSettingsInteractor::class ),
			$this->get( SearchImagesInteractor::class ),
			$this->get( GenerateImageInteractor::class ),
			$this->get( SaveMediaInteractor::class ),
			$this->get( ListHistoryInteractor::class ),
			$this->get( UploadMediaInteractor::class ),
			$this->get( ListLibraryInteractor::class ),
			$this->get( ApplyLibraryInteractor::class ),
			$this->get( DeleteHistoryInteractor::class ),
			$this->get( ListCaptionFontsInteractor::class ),
			$this->get( UploadCaptionFontInteractor::class ),
			$this->get( DeleteCaptionFontInteractor::class ),
			$this->get( TestConnectionInteractor::class )
		);
		add_action( 'rest_api_init', [ $rest, 'register' ] );

		$page = new StudioPage();
		$page->register();

		$upload_pipe = new HandleUploadFilter(
			$this->get( PrepareMediaInteractor::class ),
			$this->get( LoggerInterface::class )
		);
		add_filter( 'wp_handle_upload', [ $upload_pipe, 'filter' ], 20, 2 );
		( new AttachmentCacheBust() )->register();
	}

	/**
	 * @template T of object
	 * @param class-string<T> $id
	 * @return T
	 */
	public function get( string $id ): object {
		if ( ! isset( $this->services[ $id ] ) ) {
			throw new \RuntimeException( 'Unknown service: ' . $id );
		}
		/** @var T $service */
		$service = $this->services[ $id ];
		return $service;
	}
}
