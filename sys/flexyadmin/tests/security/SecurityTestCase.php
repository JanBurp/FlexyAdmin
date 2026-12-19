<?php

require_once(APPPATH.'/tests/CITestCase.php');

/**
 * Base class for the security regression tests.
 *
 * Users in the unittest database (db/flexyadmin_unittest_*.sql):
 * - admin/admin : super_admin (group 1)
 * - test/test   : admin (group 2) - tools + backup rights, rights on cfg_users, not super admin
 * - user/user   : user (group 3) - only tbl_* and media_*
 */
abstract class SecurityTestCase extends CITestCase {

  protected function setUp() :void {
    parent::setUp();
    error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED); // CI session/input notices in CLI
    $this->CI->load->library('flexy_auth');
    $this->CI->load->model('api/api_model'); // base class of all api models (as in the Api controller)
  }

  protected function tearDown() :void {
    $this->logout();
    $_GET  = array();
    $_POST = array();
    parent::tearDown();
  }

  /**
   * Login as one of the test users.
   * Note: flexy_auth->logout() destroys the PHP session, which doesn't work in CLI. So for switching users we
   * reset the remembered current user of flexy_auth and login again (Ion auth overwrites the session data).
   */
  protected function login($username) {
    $this->logout();
    $logged_in = $this->CI->flexy_auth->login($username, $username);
    $this->assertTrue( (bool) $logged_in, 'Login as `'.$username.'` failed (unittest database loaded?)' );
    $this->assertEquals( $username, $this->CI->flexy_auth->get_user(NULL,'str_username') );
    return $this;
  }

  /**
   * Logout without destroying the session (see login())
   */
  protected function logout() {
    $this->CI->session->unset_userdata( array('identity','str_username','email_email','user_id','old_last_login','auth_token') );
    $this->setProperty( $this->CI->flexy_auth, 'current_user', FALSE );
    $this->setProperty( $this->CI->flexy_auth, 'auth_token', '' );
    return $this;
  }

  /**
   * Call a private/protected method
   */
  protected function callPrivate($object, $method, ...$args) {
    $reflection = new ReflectionMethod($object, $method);
    $reflection->setAccessible(TRUE);
    return $reflection->invoke($object, ...$args);
  }

  /**
   * Set a private/protected property
   */
  protected function setProperty($object, $name, $value) {
    $reflection = new ReflectionProperty($object, $name);
    $reflection->setAccessible(TRUE);
    $reflection->setValue($object, $value);
    return $this;
  }

  protected function getProperty($object, $name) {
    $reflection = new ReflectionProperty($object, $name);
    $reflection->setAccessible(TRUE);
    return $reflection->getValue($object);
  }

  /**
   * Auth token of the current user (the api models need it, without it their constructor logs out)
   */
  protected function token() {
    return (string) $this->CI->flexy_auth->get_user(NULL,'auth_token');
  }

  /**
   * Call an api model with arguments (like the Api controller does), returns the result
   */
  protected function api($model, $args=array(), $method='index') {
    $model = strtolower($model);
    if (!isset($this->CI->$model)) {
      // Loading runs the constructor: give it the token so it doesn't logout
      $_GET = array('_authorization'=>$this->token());
      $this->CI->load->model('api/'.$model);
      $_GET = array();
    }
    $this->CI->$model->set_args($args);
    return $this->CI->$model->$method();
  }

  /**
   * Create a fresh api model, so the constructor runs with these request arguments ($_GET or $_POST)
   * The token of the current user is added (if logged in), unless $with_token = FALSE
   */
  protected function newApiModel($class, $args=array(), $type='GET', $with_token=TRUE) {
    if (!class_exists($class,FALSE)) {
      $_GET = array('_authorization'=>$this->token());
      $this->CI->load->model('api/'.$class);
    }
    if ($with_token and $this->CI->flexy_auth->logged_in()) $args['_authorization'] = $this->token();
    $_GET = array(); $_POST = array();
    if ($type==='GET') $_GET = $args; else $_POST = $args;
    $_SERVER['REQUEST_METHOD'] = $type;
    $model = new $class();
    $_GET = array(); $_POST = array();
    return $model;
  }

  /**
   * Row from the database (direct query)
   */
  protected function dbRow($table, $id) {
    return $this->CI->db->where('id',$id)->get($table)->row_array();
  }

}
