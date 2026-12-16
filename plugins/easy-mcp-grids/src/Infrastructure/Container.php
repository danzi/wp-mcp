<?php
declare(strict_types=1);

namespace EasyMCP\Grids\Infrastructure;

use EasyMCP\Grids\Ability\RegisterAbilities;
use EasyMCP\Grids\Admin\GridsPage;
use EasyMCP\Grids\Admin\HelperApp;
use EasyMCP\Grids\Application\Interactor\CreateGridInteractor;
use EasyMCP\Grids\Application\Interactor\DeleteGridInteractor;
use EasyMCP\Grids\Application\Interactor\ExportGridInteractor;
use EasyMCP\Grids\Application\Interactor\FilterRowsInteractor;
use EasyMCP\Grids\Application\Interactor\GetGridInteractor;
use EasyMCP\Grids\Application\Interactor\GetSettingsInteractor;
use EasyMCP\Grids\Application\Interactor\ImportGridInteractor;
use EasyMCP\Grids\Application\Interactor\ListGridsInteractor;
use EasyMCP\Grids\Application\Interactor\PatchCellsInteractor;
use EasyMCP\Grids\Application\Interactor\RenameGridInteractor;
use EasyMCP\Grids\Application\Interactor\SaveColumnInteractor;
use EasyMCP\Grids\Application\Interactor\SaveRowInteractor;
use EasyMCP\Grids\Application\Interactor\SaveSettingsInteractor;
use EasyMCP\Grids\Application\Interactor\SaveSheetInteractor;
use EasyMCP\Grids\Domain\Logger\LoggerInterface;
use EasyMCP\Grids\Domain\Repository\GridRepositoryInterface;
use EasyMCP\Grids\Infrastructure\Export\SpreadsheetFactory;
use EasyMCP\Grids\Infrastructure\Logger\WpLogger;
use EasyMCP\Grids\Infrastructure\Repository\WpGridRepository;
use EasyMCP\Grids\Infrastructure\Rest\RegisterRest;
use EasyMCP\Grids\Infrastructure\Schema\InstallSchema;

final class Container {

	/** @var array<string, object> */
	private array $services = [];

	public function boot(): void {
		( new InstallSchema() )->maybe_upgrade();

		$this->services[ LoggerInterface::class ]         = new WpLogger();
		$this->services[ GridRepositoryInterface::class ] = new WpGridRepository();
		$this->services[ SpreadsheetFactory::class ]      = new SpreadsheetFactory();

		$logger = $this->get( LoggerInterface::class );
		$grids  = $this->get( GridRepositoryInterface::class );
		$files  = $this->get( SpreadsheetFactory::class );

		$this->services[ ListGridsInteractor::class ]     = new ListGridsInteractor( $grids, $logger );
		$this->services[ GetGridInteractor::class ]       = new GetGridInteractor( $grids, $logger );
		$this->services[ CreateGridInteractor::class ]    = new CreateGridInteractor( $grids, $logger );
		$this->services[ RenameGridInteractor::class ]    = new RenameGridInteractor( $grids, $logger );
		$this->services[ DeleteGridInteractor::class ]    = new DeleteGridInteractor( $grids, $logger );
		$this->services[ SaveColumnInteractor::class ]    = new SaveColumnInteractor( $grids, $logger );
		$this->services[ SaveRowInteractor::class ]       = new SaveRowInteractor( $grids, $logger );
		$this->services[ PatchCellsInteractor::class ]    = new PatchCellsInteractor( $grids, $logger );
		$this->services[ FilterRowsInteractor::class ]    = new FilterRowsInteractor( $grids, $logger );
		$this->services[ SaveSheetInteractor::class ]     = new SaveSheetInteractor( $grids, $logger );
		$this->services[ ImportGridInteractor::class ]    = new ImportGridInteractor( $grids, $files, $logger );
		$this->services[ ExportGridInteractor::class ]    = new ExportGridInteractor( $grids, $files, $logger );
		$this->services[ GetSettingsInteractor::class ]   = new GetSettingsInteractor( $logger );
		$this->services[ SaveSettingsInteractor::class ]  = new SaveSettingsInteractor( $logger );

		$abilities = new RegisterAbilities(
			$this->get( ListGridsInteractor::class ),
			$this->get( GetGridInteractor::class ),
			$this->get( CreateGridInteractor::class ),
			$this->get( RenameGridInteractor::class ),
			$this->get( DeleteGridInteractor::class ),
			$this->get( SaveColumnInteractor::class ),
			$this->get( SaveRowInteractor::class ),
			$this->get( PatchCellsInteractor::class ),
			$this->get( FilterRowsInteractor::class ),
			$this->get( ImportGridInteractor::class ),
			$this->get( ExportGridInteractor::class ),
			$logger
		);
		add_action( 'wp_abilities_api_categories_init', [ $abilities, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ $abilities, 'register' ] );

		$rest = new RegisterRest(
			$this->get( ListGridsInteractor::class ),
			$this->get( GetGridInteractor::class ),
			$this->get( CreateGridInteractor::class ),
			$this->get( RenameGridInteractor::class ),
			$this->get( DeleteGridInteractor::class ),
			$this->get( SaveColumnInteractor::class ),
			$this->get( SaveRowInteractor::class ),
			$this->get( PatchCellsInteractor::class ),
			$this->get( FilterRowsInteractor::class ),
			$this->get( SaveSheetInteractor::class ),
			$this->get( ImportGridInteractor::class ),
			$this->get( ExportGridInteractor::class ),
			$this->get( GetSettingsInteractor::class ),
			$this->get( SaveSettingsInteractor::class )
		);
		add_action( 'rest_api_init', [ $rest, 'register' ] );

		$page = new GridsPage();
		$page->register();

		$helper = new HelperApp( $logger );
		$helper->register();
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
