<?php require_once(__DIR__.'/SecurityTestCase.php');

/**
 * Regression tests: SQL injection fixes
 * - Data_Core search (_find_term / _exists)
 * - Api_model: only safe where/select/order from requests
 * - MY_Form_validation: valid_password / is_unique with query bindings
 * - Core_res_assets::get_files(): folder filter
 * - Stats: prepared statement for visitor data
 */
class SqlInjectionTest extends SecurityTestCase {

  private $injection = "x'OR'1'='1'OR'x";

  public function testSearchTermIsEscapedInAllModes() {
    $this->login('admin');
    $total = count( $this->CI->data->table('tbl_menu')->get_result() );
    $this->assertGreaterThan( 0, $total, 'tbl_menu in test database should have rows' );

    foreach (array('like','exact','word') as $equals) {
      $result = $this->CI->data->table('tbl_menu')->find( $this->injection, array('str_title'), array('equals'=>$equals) )->get_result();
      $sql    = $this->CI->db->last_query();
      $this->assertCount( 0, $result, "Search `$equals` with injection must not return rows. SQL: $sql" );
      $this->assertStringNotContainsString( "'OR'1'='1'", $sql, "Search term must be escaped in `$equals` mode" );
    }

    // Normal search still works
    $row   = $this->CI->data->table('tbl_menu')->get_row();
    $title = $row['str_title'];
    $found = $this->CI->data->table('tbl_menu')->find( substr($title,0,4), array('str_title') )->get_result();
    $this->assertGreaterThan( 0, count($found), 'Normal search must still find rows' );
    $found = $this->CI->data->table('tbl_menu')->find( $title, array('str_title'), array('equals'=>'exact') )->get_result();
    $this->assertGreaterThan( 0, count($found), 'Exact search must still find rows' );
  }

  public function testSearchIgnoresFieldsWithSql() {
    $this->login('admin');
    // A filter with a field name containing SQL is ignored
    $result = $this->CI->data->table('tbl_menu')->find( array(array('term'=>'x','field'=>'id`OR`id','equals'=>'like','and'=>'OR')) )->get_result();
    $sql = $this->CI->db->last_query();
    $this->assertStringNotContainsString( '`id`OR`id`', $sql );
  }

  public function testApiSafeWhere() {
    $api = $this->CI->api_model;
    $allowed = array(
      array(5, 5),
      array('5', 5),
      array('-1', -1),
      array('current', 'current'),
      array('first', 'first'),
      array('_5', '_5'),
      array('', ''),
      array(array('1','2'), array(1,2)),
      array(array('str_title'=>"x' OR '1'='1"), array('str_title'=>"x' OR '1'='1")),
      array(array('tbl_menu.id'=>array(1,2)), array('tbl_menu.id'=>array(1,2))),
    );
    foreach ($allowed as $test) {
      $this->assertSame( $test[1], $this->callPrivate($api,'_safe_where',$test[0]), 'Allowed where: '.json_encode($test[0]) );
    }
    $not_allowed = array( 'id>0 AND SLEEP(1)', '1 OR 1', "1) OR (1", 'id=1', TRUE, array('1 OR 1'), array('str_title` OR 1=1 -- '=>'x'), array('str_title'=>array(array('x'))) );
    foreach ($not_allowed as $where) {
      $this->assertNull( $this->callPrivate($api,'_safe_where',$where), 'Not allowed where: '.json_encode($where) );
    }
  }

  public function testApiSafeSelectAndOrder() {
    $api = $this->CI->api_model;
    $this->assertSame( 'id,str_title', $this->callPrivate($api,'_safe_field_list','id, str_title') );
    $this->assertSame( 'tbl_menu.*',   $this->callPrivate($api,'_safe_field_list','tbl_menu.*') );
    $this->assertSame( '_str_title,id DESC,tbl_menu.order', $this->callPrivate($api,'_safe_field_list','_str_title,id DESC,tbl_menu.order',TRUE) );
    foreach (array('(SELECT gpw_password FROM cfg_users LIMIT 1) AS leak', 'id,SLEEP(1)', 'tbl_menu.id`-SLEEP(1)-`id', 'id; DROP TABLE x') as $list) {
      $this->assertNull( $this->callPrivate($api,'_safe_field_list',$list), 'Not allowed select: '.$list );
      $this->assertNull( $this->callPrivate($api,'_safe_field_list',$list,TRUE), 'Not allowed order: '.$list );
    }
  }

  public function testApiRowAndTableRefuseRawSql() {
    $this->login('admin');
    $cases = array(
      array('row',     array('table'=>'tbl_menu','where'=>'id>0 AND SLEEP(1)')),
      array('row',     array('table'=>'tbl_menu','where'=>1,'select'=>'(SELECT gpw_password FROM cfg_users LIMIT 1) AS leak')),
      array('table',   array('table'=>'tbl_menu','where'=>'1 OR 1','limit'=>10,'offset'=>0)),
      array('table',   array('table'=>'tbl_menu','order'=>'tbl_menu.id`-SLEEP(1)-`id','limit'=>10,'offset'=>0)),
      array('options', array('table'=>'tbl_menu','where'=>'1) OR (1','field'=>'self_parent')),
    );
    foreach ($cases as $case) {
      $result = $this->api($case[0], $case[1]);
      $this->assertFalse( $result['success'], $case[0].' must refuse '.json_encode($case[1]) );
      $this->assertEquals( 'WRONG ARGUMENTS', $result['error'] );
    }
    // Normal use still works
    $result = $this->api('row', array('table'=>'tbl_menu','where'=>1,'select'=>'id,str_title'));
    $this->assertTrue( $result['success'] );
  }

  public function testFormValidationUsesBindings() {
    $this->CI->load->library('form_validation');
    $_POST['id'] = '1 OR SLEEP(1)';
    $this->CI->form_validation->valid_password('Wrong1');
    $sql = $this->CI->db->last_query();
    $this->assertStringContainsString( '`id`=1', $sql );
    $this->assertStringNotContainsString( 'SLEEP', $sql );

    $this->CI->form_validation->is_unique('admin','cfg_users.str_username.id');
    $this->assertStringNotContainsString( 'SLEEP', $this->CI->db->last_query() );
    $_POST = array();

    $this->assertTrue( $this->CI->form_validation->is_unique("x' OR '1'='1", 'cfg_users.str_username'), 'Injection in is_unique must not match rows' );
    $this->assertFalse( $this->CI->form_validation->is_unique('admin', 'cfg_users.str_username'), 'is_unique must still work' );
  }

  public function testMediaFolderFilter() {
    $this->login('admin');
    $all = $this->CI->assets->get_files('pictures');
    $this->assertGreaterThan( 0, count($all) );
    $files = $this->CI->assets->get_files( 'pictures', array('folder'=>'x")OR("1') );
    $this->assertCount( 0, $files, 'Folder filter with SQL must not return files' );
    $this->assertEquals( 0, $this->CI->db->error()['code'], 'No SQL error' );
  }

  public function testStatsStoresVisitorDataLiterally() {
    $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';
    $_SERVER['HTTP_REFERER']    = "http://x'),(SELECT SLEEP(1)))-- -";
    // Stats uses the shared user agent object from load_class(): replace it with one that sees these headers
    $shared = &load_class('User_agent','libraries');
    $shared = new CI_User_agent();
    if (!$shared->is_browser()) $this->markTestSkipped('User agent not recognized as browser');

    $this->CI->load->library('stats');
    $uri = "sectest?a='b";
    $this->CI->stats->add_uri($uri);

    $row = $this->CI->db->where('str_uri',$uri)->order_by('id','DESC')->get('log_stats')->row_array();
    $this->assertNotEmpty( $row, 'Stats row must be inserted (with quotes in uri)' );
    $this->assertEquals( $_SERVER['HTTP_REFERER'], $row['str_referrer'], 'Referrer must be stored literally' );
    $this->CI->db->where('str_uri',$uri)->delete('log_stats');
  }

}
