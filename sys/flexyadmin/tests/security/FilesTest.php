<?php require_once(__DIR__.'/SecurityTestCase.php');

/**
 * Regression tests: files
 * - File controller: no path traversal via (encoded) uri segments
 * - Core_res_assets: delete_file() only inside the folder, no unconfigured folders served,
 *   no changing of file/path by non super admins
 */
class FilesTest extends SecurityTestCase {

  private function fileController() {
    require_once(APPPATH.'controllers/file/File.php');
    $file = (new ReflectionClass('File'))->newInstanceWithoutConstructor();
    $file->config = $this->CI->config;
    return $file;
  }

  public function testFileDecodeArgs() {
    $file = $this->fileController();
    $this->assertSame( array('pictures','test_01.jpg'), $this->callPrivate($file,'decode_args',array('pictures','test_01.jpg')) );
    $this->assertSame( array('pictures','my file.jpg'), $this->callPrivate($file,'decode_args',array('pictures','my%20file.jpg')) );
    $bad = array(
      array('css','%2e%2e','%2e%2e','config','database.php'),
      array('css','..','config'),
      array('pictures','..%2f..%2fconfig%2fdatabase.php'),
      array('pictures','a%5cb'),
      array('pictures','a%00b'),
      array('pictures','.'),
      array('pictures',''),
    );
    foreach ($bad as $args) {
      $this->assertFalse( $this->callPrivate($file,'decode_args',$args), 'Must be refused: '.implode('/',$args) );
    }
  }

  public function testFileIsInsideFolder() {
    $file   = $this->fileController();
    $assets = $this->CI->config->item('ASSETSFOLDER');
    $this->assertTrue(  $this->callPrivate($file,'is_inside_folder',$assets.'pictures/test_01.jpg','pictures') );
    $this->assertFalse( $this->callPrivate($file,'is_inside_folder',$assets.'pictures/../downloads/cdlabel.pdf','pictures') );
    $this->assertFalse( $this->callPrivate($file,'is_inside_folder',SITEPATH.'config/database.php','pictures') );
    $this->assertFalse( $this->callPrivate($file,'is_inside_folder',$assets.'pictures','pictures'), 'The folder itself is not a file inside the folder' );
  }

  public function testDeleteFileOnlyInsideFolder() {
    foreach (array('../..','..','x/../../y','../downloads/cdlabel.pdf','') as $name) {
      $this->assertFalse( $this->CI->assets->delete_file('pictures',$name), 'delete_file must refuse: '.$name );
    }
    $this->assertFalse( $this->CI->assets->delete_file('..','pictures') );
  }

  public function testUnconfiguredFoldersAreNotServed() {
    $this->assertFalse( $this->CI->assets->has_serve_rights('sectest_unknown','x.txt') );
    $this->assertFalse( $this->CI->assets->has_serve_rights('_thumbcache','sectest_unknown___x.jpg') );
    $this->assertTrue(  $this->CI->assets->has_serve_rights('pictures','test_01.jpg') );
    $this->assertTrue(  $this->CI->assets->has_serve_rights('_thumbcache','pictures___test_01.jpg') );
  }

  public function testMediaRowFileAndPathCanNotBeChanged() {
    $this->login('user');
    $before = $this->dbRow('res_assets',4);
    $this->CI->data->table('res_assets')->update( array('alt'=>'SECTEST','file'=>'../..','path'=>'downloads','b_exists'=>0), 4 );
    $after = $this->dbRow('res_assets',4);
    $this->assertEquals( 'SECTEST', $after['alt'] );
    $this->assertEquals( $before['file'], $after['file'] );
    $this->assertEquals( $before['path'], $after['path'] );
    $this->assertEquals( $before['b_exists'], $after['b_exists'] );
    $this->CI->db->where('id',4)->update('res_assets',array('alt'=>$before['alt']));
  }

}
