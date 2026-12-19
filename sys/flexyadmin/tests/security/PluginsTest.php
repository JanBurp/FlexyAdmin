<?php require_once(__DIR__.'/SecurityTestCase.php');

/**
 * Regression tests: plugins
 * - Plugin_handler::allowed_to_call(): own plugins only for super admin, unless config admin_rights = 'cms'
 * - Plugin_db: only backup/export, export only tables with rights
 * - Plugin_mailbox: only super admin
 * - Plugin_log: only listed logfiles, escaped output
 * - Plugin_stats: visitor data escaped
 * - MY_Email: log_body
 */
class PluginsTest extends SecurityTestCase {

  protected function setUp() :void {
    parent::setUp();
    $this->CI->load->model('plugin_handler');
    $this->CI->plugin_handler->init_plugins();
  }

  private function plugin($name) {
    $this->CI->plugin_handler->load_plugin($name);
    return $this->CI->$name;
  }

  public function testAllowedToCall() {
    $this->login('user');
    foreach (array('plugin_test','plugin_mailbox','plugin_uri','plugin_log','plugin_video_code','plugin_create_video_thumbs','plugin_cleanup','plugin_nonexisting') as $plugin) {
      $this->assertFalse( $this->CI->plugin_handler->allowed_to_call($plugin), '`user` may not call '.$plugin );
    }
    foreach (array('plugin_stats','plugin_update','plugin_sitemap','plugin_db') as $plugin) {
      $this->assertTrue( $this->CI->plugin_handler->allowed_to_call($plugin), '`user` may call '.$plugin );
    }
    $this->assertEquals( '', $this->CI->plugin_handler->call_plugin_admin_api('plugin_test',array()), 'No phpinfo for user' );

    $this->login('admin');
    foreach (array('plugin_test','plugin_mailbox','plugin_uri','plugin_stats') as $plugin) {
      $this->assertTrue( $this->CI->plugin_handler->allowed_to_call($plugin), '`admin` may call '.$plugin );
    }
  }

  public function testPluginDb() {
    $this->login('test');
    $db = $this->plugin('plugin_db');
    $this->assertEquals( '', $db->_admin_api(array('_filename')), 'Private methods may not be called' );
    $this->assertEquals( '', $db->_admin_api(array('_exportable_tables')) );
    $tables = $this->callPrivate($db,'_exportable_tables');
    $this->assertNotEmpty( $tables );
    foreach ($tables as $table) {
      $this->assertDoesNotMatchRegularExpression( '/^(cfg|log)_/', $table );
    }
    $this->assertContains( 'tbl_menu', $tables );
  }

  public function testMailboxOnlySuperAdmin() {
    $this->login('user');
    $mailbox = $this->plugin('plugin_mailbox');
    $out = $mailbox->_admin_api(array());
    $this->assertStringContainsString( 'text-danger', $out, 'user gets a no-rights message' );
    $this->assertStringNotContainsString( 'emails', $out );

    $this->login('admin');
    $this->assertStringContainsString( 'Email not found', $mailbox->_admin_api(array('show','99999')) );
  }

  public function testLogPluginOnlyListedFiles() {
    $this->login('admin');
    $log = $this->plugin('plugin_log');
    foreach (array('../config/database.php','../../sys/flexyadmin/config/config.php') as $file) {
      $_POST = array('logfiles'=>$file);
      $out = $log->_admin_api();
      $this->assertStringNotContainsString( '$db[', $out );
      $this->assertStringNotContainsString( 'encryption_key', $out );
    }
    $_POST = array();
  }

  public function testStatsAreEscaped() {
    $this->login('admin');
    $stats = $this->plugin('plugin_stats');
    $stats->MonthTxt = 'test';
    $stats->Data = array(
      'top_10_referers' => array(
        array('referer'=>'javascript:alert(1)','hits'=>3),
        array('referer'=>'http://evil/"><img src=x onerror=alert(2)>','hits'=>2),
        array('referer'=>'https://www.example.com/page','hits'=>1),
      ),
      'top_10_pages'    => array( array('page'=>'"><svg onload=alert(3)>','hits'=>1) ),
      'top_10_google'   => array( array('search'=>'q=<b>x</b>','hits'=>1) ),
    );
    $this->setProperty($stats,'content','');
    foreach (array_keys($stats->Data) as $type) $this->callPrivate($stats,'_show_stat',$type);
    $out = $this->getProperty($stats,'content');

    $this->assertStringNotContainsString( '<img src=x', $out );
    $this->assertStringNotContainsString( '<svg', $out );
    $this->assertStringNotContainsString( '<b>x</b>', $out );
    $this->assertStringNotContainsString( 'href="javascript:', $out );
    $this->assertStringContainsString( 'href="https://www.example.com/page"', $out );
    $this->assertStringContainsString( 'rel="noopener noreferrer"', $out );
  }

  public function testEmailLogBody() {
    $this->CI->load->library('email');
    $this->assertTrue( $this->CI->email->log_body );
    $this->CI->email->log_body = FALSE;
    @$this->CI->email->send(); // no recipient: fails, but must reset log_body
    $this->assertTrue( $this->CI->email->log_body, 'log_body is reset after send()' );

    // Login mails switch it off before sending
    $source = file_get_contents(APPPATH.'libraries/Flexy_auth.php');
    $this->assertGreaterThanOrEqual( 2, substr_count($source,'$this->email->log_body = FALSE;') );
  }

}
