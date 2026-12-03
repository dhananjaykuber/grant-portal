<?php
/**
 * Main plugin class.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal;

/**
 * Entry point that wires the plugin's features into WordPress.
 */
final class Plugin {

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Absolute path to the main plugin file.
	 *
	 * @var string
	 */
	private readonly string $file;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	private readonly string $version;

	/**
	 * The rules for applying, shared with blocks that need them
	 * (e.g. the Applicant Dashboard). Set in boot().
	 *
	 * @var Applications\ApplicationService|null
	 */
	private ?Applications\ApplicationService $application_service = null;

	/**
	 * Public funding numbers, for the Program Stats block.
	 *
	 * @var Awards\FundingStats|null
	 */
	private ?Awards\FundingStats $funding_stats = null;

	/**
	 * The invisible CAPTCHA, for the registration and login forms.
	 *
	 * @var Security\Recaptcha|null
	 */
	private ?Security\Recaptcha $recaptcha = null;

	/**
	 * Constructor.
	 *
	 * @param string $file    Absolute path to the main plugin file.
	 * @param string $version Plugin version.
	 */
	public function __construct( string $file, string $version ) {
		$this->file    = $file;
		$this->version = $version;
	}

	/**
	 * Registers all hooks. Safe to call more than once.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Re-runs setup (roles, permalinks) after the code is updated.
		( new Core\Upgrader() )->register();

		// Shared by every class that loads scripts or styles.
		$assets = new Core\Assets();

		// The application form's fields and rules, shared by meta, validation and storage.
		$form_schema = new Applications\FormSchema();

		// Post types.
		( new PostTypes\Program() )->register();
		( new PostTypes\Application() )->register();

		// Post statuses.
		( new PostStatuses\ApplicationStatuses() )->register();

		// Taxonomies.
		( new Taxonomies\FocusArea() )->register();
		( new Taxonomies\ProgramType() )->register();

		// Meta fields.
		( new Meta\ProgramMeta() )->register();
		( new Meta\ApplicationMeta( $form_schema ) )->register();

		// Queries.
		( new Query\ProgramQuery() )->register();

		// Block editor.
		( new Editor\ProgramDetailsPanel( $assets ) )->register();
		( new Blocks\BlockStyles( $assets ) )->register();
		( new Blocks\BlockTypes() )->register();
		( new Blocks\LoginVisibility() )->register();
		( new Bindings\ProgramDataSource() )->register();

		// Accounts: who is staff, where logged-in users go, pages only guests may see,
		// applicants kept on the front end, and Log in / Log out links.
		$user_types = new Users\UserTypes();
		$redirects  = new Users\Redirects( $user_types );
		( new Users\GuestOnlyPages( $redirects, array( 'grant-portal/registration-form', 'grant-portal/login-form', 'grant-portal/forgot-password-form', 'grant-portal/reset-password-form' ) ) )->register();
		( new Users\AdminAccess( $user_types, $redirects ) )->register();
		( new Users\AccountLinks( $user_types, $redirects ) )->register();

		// REST API.
		// Invisible CAPTCHA on registration and login (off until keys are set in wp-config.php).
		$this->recaptcha = new Security\Recaptcha();
		$this->recaptcha->register();

		( new Rest\RegistrationEndpoint( new Users\Registration(), $redirects, $this->recaptcha ) )->register();
		( new Rest\LoginEndpoint( new Users\Login(), $redirects, $this->recaptcha ) )->register();

		// "Forgot password?" on the site's own pages (/forgot-password/, /reset-password/).
		$password_reset = new Users\PasswordReset();
		$password_reset->register();
		( new Rest\PasswordEndpoint( $password_reset, $redirects, $this->recaptcha ) )->register();

		// Applications and their documents share one repository and one set of rules.
		$application_repository    = new Applications\ApplicationRepository( $form_schema );
		$application_service       = new Applications\ApplicationService( $application_repository, new Applications\ApplicationValidator( $form_schema ) );
		$this->application_service = $application_service;
		$document_service          = new Documents\DocumentService( $application_service, $application_repository, new Documents\DocumentStorage(), $form_schema );

		$document_service->register();
		( new Rest\ApplicationsEndpoint( $application_service ) )->register();
		( new Rest\DocumentsEndpoint( $document_service ) )->register();

		// Reviewing: scores, internal notes, status changes and awards (from program budgets).
		$lock           = new Database\Lock();
		$award_service  = new Awards\AwardService( new Awards\AwardRepository(), $lock );
		$review_service = new Review\ReviewService( $application_repository, $application_service, new Review\ScoreRepository(), new Review\NoteRepository(), $form_schema, $award_service, $lock );
		$review_service->register();
		( new Rest\ReviewEndpoint( $review_service ) )->register();

		// Live updates in the workspace: who is viewing, and status changes.
		( new Review\Presence( $application_repository ) )->register();

		// Emails applicants about decisions (award, changes needed, declined).
		( new Notifications\DecisionEmails( $application_repository ) )->register();

		// The application form page: logged-out visitors log in first, then come back.
		( new Applications\ApplyPage() )->register();
		( new Applications\DashboardPage() )->register();

		// Admin pages.
		( new Admin\ReviewPage( $assets ) )->register();

		// CSV export of the review queue (managers and admins).
		( new Admin\ExportDownload( new Review\ApplicationExport( $application_repository, new Awards\AwardRepository(), $form_schema ) ) )->register();

		// Budget used and applications received, per program: Programs list and editor panel.
		$program_summaries = new Awards\ProgramSummaries( new Awards\AwardRepository(), $application_repository );
		( new Admin\ProgramColumns( $program_summaries ) )->register();
		( new Rest\ProgramSummaryField( $program_summaries ) )->register();

		// Public funding numbers (home page).
		$this->funding_stats = new Awards\FundingStats( $program_summaries, new Awards\AwardRepository() );
		$this->funding_stats->register();

		/**
		 * Fires after Grant Portal has booted.
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'grant_portal_loaded', $this );
	}

	/**
	 * Loads translations.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'grant-portal', false, dirname( plugin_basename( $this->file ) ) . '/languages' );
	}

	/**
	 * Absolute path to the main plugin file.
	 *
	 * @return string
	 */
	public function file(): string {
		return $this->file;
	}

	/**
	 * Plugin version.
	 *
	 * @return string
	 */
	public function version(): string {
		return $this->version;
	}

	/**
	 * The shared application service: \GrantPortal\plugin()->applications().
	 *
	 * @return Applications\ApplicationService
	 */
	public function applications(): Applications\ApplicationService {
		$this->boot();

		return $this->application_service;
	}

	/**
	 * Public funding numbers: \GrantPortal\plugin()->funding_stats().
	 *
	 * @return Awards\FundingStats
	 */
	public function funding_stats(): Awards\FundingStats {
		$this->boot();

		return $this->funding_stats;
	}

	/**
	 * The invisible CAPTCHA: \GrantPortal\plugin()->recaptcha().
	 *
	 * @return Security\Recaptcha
	 */
	public function recaptcha(): Security\Recaptcha {
		$this->boot();

		return $this->recaptcha;
	}
}
