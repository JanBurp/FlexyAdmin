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
       // Security: only public api methods of the model itself (not of Api_Model/CI_Model, not starting with _)
       if ($result===NULL and !$this->_is_api_method($this->$model,$method)) {
         return $this->_result( array( 'api'=>$model, 'error'=>'`_api/'.$model.'/'.$method."` doesn't exists." ) );
       }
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

  /**
   * Security: is $method a public method that is declared in the api model itself (or its own parents below Api_Model)?
   */
  private function _is_api_method($object, $method) {
    if (!is_string($method) or $method==='' or substr($method,0,1)==='_') return FALSE;
    if (!method_exists($object,$method)) return FALSE;
    $reflection = new ReflectionMethod($object,$method);
    if (!$reflection->isPublic() or $reflection->isStatic()) return FALSE;
    $class = strtolower($reflection->getDeclaringClass()->getName());
    return !in_array($class, array('api_model','ci_model'));
  }


}

?>