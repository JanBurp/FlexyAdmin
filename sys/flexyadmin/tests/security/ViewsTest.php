<?php require_once(__DIR__.'/SecurityTestCase.php');

/**
 * Regression tests: escaping in admin views (XSS)
 */
class ViewsTest extends SecurityTestCase {

  private $xss = '"><img src=x onerror=alert(1)>';

  public function testMailViews() {
    $email = array(
      'date'     => '2026-12-19',
      'reply-to' => 'evil'.$this->xss.'@example.com',
      'subject'  => 'Subject'.$this->xss,
      'body'     => '<p>Hello</p><script>alert(2)</script>',
    );
    $out = $this->CI->load->view('admin/plugins/mail', array('email'=>$email), TRUE);
    $this->assertStringNotContainsString( '<img src=x', $out );
    $this->assertStringNotContainsString( '<script>', $out );
    $this->assertStringContainsString( '<iframe sandbox=""', $out, 'Body in sandboxed iframe' );

    $out = $this->CI->load->view('admin/plugins/mailbox', array('emails'=>array('0"><x'=>$email)), TRUE);
    $this->assertStringNotContainsString( '<img src=x', $out );
    $this->assertStringNotContainsString( '"><x', $out );
  }

  public function testGridView() {
    $data = array(
      1 => array('a'=>NULL, 'b'=>'x" onmouseover="alert(1)', 'c'=>'<b>bold</b>'),
    );
    $out = $this->CI->load->view('admin/grid', array('title'=>'T','headers'=>array('a','b','c'),'data'=>$data,'info'=>array()), TRUE);
    $this->assertStringNotContainsString( 'data-value="x" onmouseover=', $out, 'data-value must be escaped' );
    $this->assertStringContainsString( 'data-value="x&quot; onmouseover=&quot;alert(1)"', $out );
    $this->assertStringContainsString( 'data-value=""', $out, 'NULL value gives an empty attribute' );
  }

  public function testEditorImageView() {
    $vars = array(
      'alt'            => "a'||alert(3)||'".$this->xss,
      'src'            => 'x'.$this->xss,
      'path'           => 'pictures'.$this->xss,
      'index_page'     => '',
      'user'           => array('auth_token'=>'token','str_filemanager_view'=>"small';alert(4);'"),
      'language'       => "nl';alert(5);'",
      'lang_keys'      => array(),
      'tinymceOptions' => array(),
    );
    $out = $this->CI->load->view('admin/editor_image', $vars, TRUE);
    $this->assertStringNotContainsString( '<img src=x', $out );
    $this->assertStringNotContainsString( "'||alert(3)||'", $out );
    $this->assertStringNotContainsString( "small';alert(4)", $out );
    $this->assertStringNotContainsString( "nl';alert(5)", $out );
  }

}
