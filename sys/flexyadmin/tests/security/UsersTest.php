<?php require_once(__DIR__.'/SecurityTestCase.php');

/**
 * Regression tests: changing users (Core_cfg_users)
 * - own row (without normal rights on cfg_users): only safe fields
 * - non super admins: no groups higher than their own, only users they may see
 *
 * Note: in PHPUNIT_TEST the data models always use user_id=0, so a fresh model is made after login
 * and the user id is set.
 */
class UsersTest extends SecurityTestCase {

  private function usersModel($username) {
    $this->login($username);
    $this->CI->data->table('cfg_users'); // makes sure the class is loaded
    $model = new Core_cfg_users();
    $model->table('cfg_users');
    $this->setProperty( $model, 'user_id', $this->CI->flexy_auth->get_user(NULL,'id') );
    return $model;
  }

  private function groupsOf($user_id) {
    $rows = $this->CI->db->where('id_user',$user_id)->order_by('id_user_group')->get('rel_users__groups')->result_array();
    return array_column($rows,'id_user_group');
  }

  public function testOwnRowOnlySafeFields() {
    $model  = $this->usersModel('user');   // id 2, group 3, no rights on cfg_users
    $before = $this->dbRow('cfg_users',2);
    $groups = $this->groupsOf(2);
    $model->update( array('str_filemanager_view'=>'list','b_active'=>0,'cfg_user_groups'=>1,'rel_users__groups'=>1), 2 );
    $after = $this->dbRow('cfg_users',2);
    $this->assertEquals( 'list', $after['str_filemanager_view'], 'Safe field is saved' );
    $this->assertEquals( $before['b_active'], $after['b_active'], 'b_active may not be changed by the user' );
    $this->assertEquals( $groups, $this->groupsOf(2), 'Groups may not be changed by the user' );
    $this->CI->db->where('id',2)->update('cfg_users',array('str_filemanager_view'=>$before['str_filemanager_view']));
  }

  public function testNoHigherGroups() {
    $model  = $this->usersModel('test');   // id 3, group 2 (admin)
    $groups = $this->groupsOf(3);
    $result = $model->update( array('cfg_user_groups'=>1), 3 );
    $this->assertFalse( $result, 'Assigning super_admin group must fail' );
    $this->assertFalse( $model->get_query_info('validation') );
    $this->assertEquals( $groups, $this->groupsOf(3), 'Groups unchanged' );

    $this->assertTrue(  $this->callPrivate($model,'_allowed_groups',array(2,3)) );
    $this->assertTrue(  $this->callPrivate($model,'_allowed_groups','3') );
    $this->assertFalse( $this->callPrivate($model,'_allowed_groups',array(1)) );
    $this->assertFalse( $this->callPrivate($model,'_allowed_groups','1|3') );
    $this->assertFalse( $this->callPrivate($model,'_allowed_groups',array(array('id'=>1))) );
    $this->assertFalse( $this->callPrivate($model,'_allowed_groups','x') );
  }

  public function testOnlyUsersWithSameOrLessRights() {
    $model = $this->usersModel('test');    // group 2 may not change admin (group 1)
    $admin = $this->dbRow('cfg_users',1);

    $model->update( array('str_language'=>($admin['str_language']==='en'?'nl':'en')), 1 );
    $this->assertEquals( $admin, $this->dbRow('cfg_users',1), 'admin may not be changed by test' );

    $model->delete( 1 );
    $this->assertNotEmpty( $this->dbRow('cfg_users',1), 'admin may not be deleted by test' );

    // user (group 3) may be changed
    $user = $this->dbRow('cfg_users',2);
    $model->update( array('str_filemanager_view'=>'list'), 2 );
    $this->assertEquals( 'list', $this->dbRow('cfg_users',2)['str_filemanager_view'] );
    $this->CI->db->where('id',2)->update('cfg_users',array('str_filemanager_view'=>$user['str_filemanager_view']));
  }

}
