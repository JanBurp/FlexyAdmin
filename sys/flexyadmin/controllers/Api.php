<?php require_once(APPPATH."core/AjaxController.php");

/** \ingroup controllers
 * API Controller
 *
 * @author: Jan den Besten
 * @copyright: (c) Jan den Besten
 */

class Api extends AjaxController {
	
	public function __construct()	{
    parent::__construct();
    $this->load->model('api/api_model');
  }
  
  public function index() {
    $args=func_get_args();
    $model=array_shift($args);
    $method=array_shift($args);
    if (!$method) $method='index';
    
    // does api model exists?
    if (strtolower($model)!='apimodel') {

      if (file_exists(APPPATH.'/models/api/'.ucfirst($model).'.php') or file_exists(SITEPATH.'/models/api/'.ucfirst($model).'.php')) {
       // Load Model
       $this->load->model('api/'.$model);
       // Not allowed (401 / no rights)? Return that result and don't call the method
       $result = $this->$model->get_blocked_result();
       // Call model/method
       if ($result===NULL) $result=$this->$model->$method($args);
       // Als result geen array is (maar HTML bijvoorbeeld) echo het result en die.
       if (!is_array($result)) {
         echo $result;
         die();
       }
       // Result
       $result['api']=$model;
       // CORS?
       $result['cors']=$this->$model->get_cors();
       return $this->_result( $result );
     }
      
    }
    
    // does not exists: just return nothing (empty page)
    return $this->_result( array( 'api'=>$model, 'error'=>'`_api/'.$model."` doesn't exists." ) );
  }


}

?>