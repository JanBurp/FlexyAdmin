<?php require_once(__DIR__.'/SecurityTestCase.php');

/**
 * Regression tests: rights in the API
 * - Api_model constructor: no rights => the method is not called (get_blocked_result)
 * - Api controller: only public methods of the api model itself
 * - Media api: rights, path traversal in `where`, protected fields
 * - Tools api: raw SQL only for super admin, no system tables, rights
 * - User api: edit rights and group hierarchy
 * - Row api: media rows must be in the given path
 * - Table api: media grid only returns files of the given path
 */
class ApiAccessTest extends SecurityTestCase {

  private $picture_id   = 4;              // pictures/test_01.jpg in unittest database
  private $picture_file = 'test_01.jpg';
  private $sectest_dir;
  private $sectest_link;

  protected function setUp() :void {
    parent::setUp();
    $this->sectest_dir  = $this->CI->config->item('ASSETSFOLDER').'pictures/_sectest_dir';
    $this->sectest_link = $this->CI->config->item('ASSETSFOLDER').'pictures/_sectest_link';
  }

  protected function tearDown() :void {
    if (is_dir($this->sectest_dir)) rmdir($this->sectest_dir);
    if (is_link($this->sectest_link)) unlink($this->sectest_link);
    parent::tearDown();
  }

  public function testConstructorBlocksWithoutRights() {
    $this->login('user');
    $this->assertNotNull( $this->newApiModel('Row', array('table'=>'cfg_user_groups'))->get_blocked_result(), 'user has no rights on cfg_user_groups' );
    $this->assertNotNull( $this->newApiModel('Row', array('table'=>'res_assets'))->get_blocked_result(), 'res_assets without path: no rights' );
    $this->assertNull( $this->newApiModel('Row', array('table'=>'cfg_users','where'=>'current'))->get_blocked_result(), 'own user row is allowed' );
    $this->assertNull( $this->newApiModel('Row', array('table'=>'res_assets','path'=>'pictures'))->get_blocked_result(), 'media rights per path' );
    $this->assertNotNull( $this->newApiModel('Row', array('table'=>'cfg_users','where'=>'1'))->get_blocked_result(), 'other user row is not allowed' );

    $this->login('admin');
    $this->assertNull( $this->newApiModel('Row', array('table'=>'cfg_user_groups'))->get_blocked_result() );
  }

  public function testOnlyApiMethodsCanBeCalled() {
    require_once(APPPATH.'controllers/Api.php');
    $controller = (new ReflectionClass('Api'))->newInstanceWithoutConstructor();
    $this->login('admin');
    $this->api('auth', array(), 'check');
    $auth = $this->CI->auth;
    $this->assertTrue(  $this->callPrivate($controller,'_is_api_method',$auth,'check') );
    $this->assertTrue(  $this->callPrivate($controller,'_is_api_method',$auth,'index') );
    foreach (array('__construct','get_cors','set_args','get_blocked_result','_result_ok','nope','') as $method) {
      $this->assertFalse( $this->callPrivate($controller,'_is_api_method',$auth,$method), 'Must not be callable: '.$method );
    }
  }

  public function testMediaWhereTraversal() {
    $this->login('admin');
    mkdir($this->sectest_dir);
    symlink('/etc/hosts', $this->sectest_link);
    foreach (array('../..','..','/etc/hosts','../downloads/cdlabel.pdf','_sectest_dir',"test_01.jpg\0x",'a\\b','sub//x.jpg','_sectest_link') as $where) {
      foreach (array(array(), array('data'=>array('alt'=>'x'))) as $extra) {
        $result = $this->api('media', array('POST'=>array_merge(array('path'=>'pictures','where'=>$where),$extra)));
        $this->assertFalse( $result['success'], 'Media must refuse where='.json_encode($where) );
        $this->assertEquals( 'WRONG ARGUMENTS', $result['error'] );
      }
    }
    $this->assertTrue( is_dir($this->sectest_dir), 'Directory must not be deleted' );
    $media = $this->CI->media;
    $this->assertEquals( $this->picture_file, $this->callPrivate($media,'_safe_file','pictures',$this->picture_file) );
    $this->assertFalse( $this->callPrivate($media,'_safe_file','pictures','_sectest_dir') );
    $this->assertFalse( $this->callPrivate($media,'_safe_file','pictures','sub/../'.$this->picture_file) );
    $this->assertFalse( $this->callPrivate($media,'_safe_file','pictures','_sectest_link'), 'Symlink out of the folder' );
    $this->assertEquals( 'nope.jpg', $this->callPrivate($media,'_safe_file','pictures','nope.jpg'), 'A missing file is allowed (info update)' );
    $this->assertEquals( 'sub/nope.jpg', $this->callPrivate($media,'_safe_file','pictures','sub/nope.jpg') );
  }

  public function testMediaUpdateIgnoresProtectedFields() {
    $this->login('admin');
    $before = $this->dbRow('res_assets',$this->picture_id);
    $result = $this->api('media', array('POST'=>array('path'=>'pictures','where'=>$this->picture_file,'data'=>array('alt'=>'SECTEST','path'=>'downloads','file'=>'evil.jpg','id'=>99))));
    $this->assertTrue( $result['success'] );
    $after = $this->dbRow('res_assets',$this->picture_id);
    $this->assertEquals( 'SECTEST', $after['alt'] );
    $this->assertEquals( $before['path'], $after['path'] );
    $this->assertEquals( $before['file'], $after['file'] );
    $this->CI->db->where('id',$this->picture_id)->update('res_assets',array('alt'=>$before['alt']));
  }

  public function testMediaNeedsTheRightRights() {
    // The old checks `!$this->_has_rights(..)>=RIGHTS_EDIT` never refused anything.
    // Give the `user` group (3) only SHOW rights (in the test database, restored afterwards).
    $group = $this->dbRow('cfg_user_groups',3);
    $this->CI->db->where('id',3)->update('cfg_user_groups',array('b_add'=>0,'b_edit'=>0,'b_delete'=>0));
    try {
      $this->login('user');
      $this->assertEquals( RIGHTS_SHOW, $this->CI->flexy_auth->has_rights('media_pictures') );
      $this->_testMediaWithShowRights();
    }
    finally {
      $this->CI->db->where('id',3)->update('cfg_user_groups',array('b_add'=>$group['b_add'],'b_edit'=>$group['b_edit'],'b_delete'=>$group['b_delete']));
    }
  }

  private function _testMediaWithShowRights() {
    $before = $this->dbRow('res_assets',$this->picture_id);
    $cases = array(
      'update' => array('path'=>'pictures','where'=>$this->picture_file,'data'=>array('alt'=>'SECTEST')),
      'delete' => array('path'=>'pictures','where'=>$this->picture_file),
      'upload' => array('path'=>'pictures'),
    );
    foreach ($cases as $action => $args) {
      $result = $this->api('media', array('POST'=>$args));
      $this->assertFalse( $result['success'], 'Media '.$action.' must be refused with only SHOW rights' );
    }
    $this->assertEquals( $before, $this->dbRow('res_assets',$this->picture_id), 'Media row must be unchanged' );
    // Reading is allowed
    $result = $this->api('media', array('path'=>'pictures'));
    $this->assertTrue( $result['success'] );
  }

  public function testToolsForNonSuperAdmin() {
    $this->login('test');
    $result = $this->api('tools', array('sql'=>'SELECT 1'), 'db_import');
    $this->assertEquals( 401, $result['status'], 'db_import only for super admin' );

    $result = $this->api('tools', array('table'=>'cfg_users','fields'=>'gpw_password','value'=>'x','test'=>1), 'fill');
    $this->assertFalse( $result['success'], 'fill in cfg_users not allowed' );
    $result = $this->api('tools', array('table'=>'rel_users__groups','fields'=>'id_user_group','value'=>1,'test'=>1), 'fill');
    $this->assertFalse( $result['success'], 'fill in rel_users__groups not allowed' );
    $result = $this->api('tools', array('table'=>'tbl_menu','fields'=>'str_title','value'=>'x','test'=>1,'where'=>'1=1 OR SLEEP(1)'), 'fill');
    $this->assertEquals( 'WRONG ARGUMENTS', $result['error'], 'fill with raw where not allowed' );
    $result = $this->api('tools', array('table'=>'tbl_menu','fields'=>'(SELECT 1)','value'=>'x','test'=>1), 'fill');
    $this->assertEquals( 'WRONG ARGUMENTS', $result['error'], 'fill with SQL as field not allowed' );
    $result = $this->api('tools', array('table'=>'tbl_menu','fields'=>'str_title','value'=>'x','test'=>1,'where'=>1), 'fill');
    $this->assertTrue( $result['success'], 'fill (test mode) in own table is allowed' );

    $result = $this->api('tools', array('search'=>'a','fields'=>'cfg_users.gpw_password','test'=>1), 'search');
    $this->assertCount( 0, $result['data']['searched_fields'], 'search in cfg_users not allowed' );
    $result = $this->api('tools', array('search'=>'a','test'=>1), 'search');
    foreach ($result['data']['searched_fields'] as $field) {
      $this->assertDoesNotMatchRegularExpression( '/^(cfg|log|res|rel)_/', $field );
    }
  }

  public function testToolsForSuperAdmin() {
    $this->login('admin');
    $result = $this->api('tools', array('sql'=>'SELECT 1'), 'db_import');
    $this->assertTrue( $result['success'] );
    $result = $this->api('tools', array('search'=>'Con(','regex'=>true,'test'=>1), 'search');
    $this->assertFalse( $result['success'], 'Invalid regex gives an error' );
    $this->assertNotEmpty( $result['error'] );
  }

  public function testUserApi() {
    $this->login('user');
    $result = $this->api('user', array('action'=>'new','email'=>'info@flexyadmin.com'));
    $this->assertEquals( 401, $result['status'], 'user has no edit rights on cfg_users' );

    $this->login('test');
    $user_api = $this->CI->user;
    $this->assertFalse( $this->callPrivate($user_api,'_may_manage_user',$this->CI->flexy_auth->get_user(1)), 'test may not manage admin' );
    $this->assertTrue(  $this->callPrivate($user_api,'_may_manage_user',$this->CI->flexy_auth->get_user(2)), 'test may manage user' );

    $admin_before = $this->dbRow('cfg_users',1);
    $result = $this->api('user', array('action'=>'setgroup','where'=>array(1)));
    $this->assertFalse( $result['success'] );
    $result = $this->api('user', array('action'=>'new','where'=>array(1)));
    $this->assertFalse( $result['success'] );
    $this->assertEquals( $admin_before['gpw_password'], $this->dbRow('cfg_users',1)['gpw_password'], 'admin password unchanged' );
  }

  public function testRowMediaRowsMustBeInPath() {
    $this->login('user');
    $row = $this->newApiModel('Row', array('table'=>'res_assets','path'=>'pictures'));
    $this->assertTrue(  $this->callPrivate($row,'_media_rows_in_path',$this->picture_id,'pictures') );
    $this->assertFalse( $this->callPrivate($row,'_media_rows_in_path',$this->picture_id,'downloads') );
    $this->assertFalse( $this->callPrivate($row,'_media_rows_in_path',array($this->picture_id,1),'pictures') );
    $this->assertFalse( $this->callPrivate($row,'_media_rows_in_path','first','pictures') );

    $result = $this->api('row', array('table'=>'res_assets','path'=>'downloads','where'=>$this->picture_id));
    $this->assertFalse( $result['success'] );
    $result = $this->api('row', array('POST'=>array('table'=>'res_assets','path'=>'downloads','where'=>array($this->picture_id))));
    $this->assertFalse( $result['success'] );
    $this->assertNotEmpty( $this->dbRow('res_assets',$this->picture_id), 'Row must not be deleted' );
  }

  public function testMediaGridOnlyReturnsGivenPath() {
    $this->login('user');
    $pictures = $this->CI->db->where('path','pictures')->where('b_exists',1)->count_all_results('res_assets');
    foreach (array(FALSE,TRUE) as $as_grid) {
      $result = $this->api('table', array('table'=>'res_assets','path'=>'pictures','as_grid'=>$as_grid,'limit'=>50,'offset'=>0,'order'=>'','filter'=>''));
      $this->assertTrue( $result['success'] );
      $this->assertCount( $pictures, $result['data'], 'Only files from `pictures` (as_grid='.json_encode($as_grid).')' );
    }
  }

}
