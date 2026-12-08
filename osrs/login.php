<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (isset($_SESSION['login_id'])) {
    header('Location: index.php?page=home');
    exit;
}
include('./db_connect.php');
ob_start();
$db_ready = false;
if ($conn instanceof mysqli) {
    $cls_chk = $conn->query("SHOW TABLES LIKE 'classes'");
    $system_qry = $conn->query("SELECT * FROM system_settings LIMIT 1");
    if ($system_qry && $system_qry instanceof mysqli_result) {
        if ($cls_chk && $cls_chk instanceof mysqli_result && $cls_chk->num_rows > 0) {
            $db_ready = true;
        }
        if ($system_qry->num_rows > 0) {
            $system = $system_qry->fetch_array();
            if (is_array($system)) {
                foreach ($system as $k => $v) {
                    $_SESSION['system'][$k] = $v;
                }
            }
        }
    }
}
if (!isset($_SESSION['system']['name'])) {
    $_SESSION['system']['name'] = 'Online Student Result System';
}
ob_end_flush();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta content="width=device-width, initial-scale=1.0" name="viewport">

  <title>Login | <?php echo htmlspecialchars($_SESSION['system']['name']) ?></title>
 	

<?php include('./header.php'); ?>

</head>
<style>
	body.login-theme-body {
		width: 100%;
	    height: 100%;
	    position: fixed;
	    top: 0;
	    left: 0;
      align-items: center !important;
	    background: radial-gradient(circle at top left, #1d4ed8 0%, #0f172a 48%, #0f766e 100%) !important;
	}
	main#main{
		width:100%;
		height: calc(100%);
		display: flex;
	}
  .login-card-modern {
    border-radius: 16px !important;
    border: 1px solid rgba(255, 255, 255, 0.2) !important;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45) !important;
    background: rgba(255, 255, 255, 0.97) !important;
  }
  .login-brand-badge {
    width: 60px;
    height: 60px;
    border-radius: 16px;
    background: linear-gradient(135deg, #2563eb, #4f46e5);
    color: #fff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.6rem;
    box-shadow: 0 10px 25px rgba(37, 99, 235, 0.35);
    margin-bottom: 12px;
  }
</style>

<body class="login-theme-body">


  <main id="main" >
  	
  		<div class="align-self-center w-100 px-3">
        <div class="text-center mb-3">
          <div class="login-brand-badge"><i class="fas fa-graduation-cap"></i></div>
          <h4 class="text-white font-weight-bold mb-1"><?php echo htmlspecialchars($_SESSION['system']['name']) ?></h4>
          <p class="text-light small mb-0" style="opacity: 0.8;">Admin Portal &amp; Student Result Lookup</p>
        </div>
  		<div id="login-center" class="row justify-content-center">
  			<div class="card col-md-4 login-card-modern">
  				<div class="card-body p-4">
            <?php if (!$db_connected || !$db_ready): ?>
            <div class="alert alert-warning small">
              <strong>Database Setup Needed:</strong>
              <?php echo !$db_connected ? 'Cannot connect to MySQL yet.' : 'Database tables are not imported yet.'; ?>
              <a href="db_setup.php" class="alert-link font-weight-bold">Run 1-Click DB Setup &rarr;</a>
            </div>
            <?php endif; ?>
  					<form id="login-form" >
  						<div class="form-group">
  							<label for="username" class="control-label text-dark">Username</label>
  							<input type="text" id="username" name="username" class="form-control form-control-sm">
  						</div>
  						<div class="form-group">
  							<label for="password" class="control-label text-dark">Password</label>
  							<input type="password" id="password" name="password" class="form-control form-control-sm">
  						</div>
  						<div class="w-100 d-flex justify-content-center align-items-center">
                <button type="submit" id="login-submit-btn" class="btn-sm btn-block btn-wave col-md-4 btn-primary m-0 mr-1">Login</button>
                <button class="btn-sm btn-block btn-wave col-md-4 btn-success m-0" type="button" id="view_result">View Result</button>
              </div>
  					</form>
  				</div>
  			</div>
  		</div>
  		</div>
  </main>

  <a href="#" class="back-to-top"><i class="icofont-simple-up"></i></a>
<div class="modal fade" id="view_student_results" role='dialog'>
    <div class="modal-dialog modal-md" role="document">
      <div class="modal-content">
        <div class="modal-header">
        <h5 class="modal-title"></h5>
      </div>
      <div class="modal-body">
        <div class="container-fluid">
          <form id="vsr-frm">
            <div class="form-group">
                <label for="student_code" class="control-label text-dark">Student ID #:</label>
                <input type="text" id="student_code" name="student_code" class="form-control form-control-sm">
              </div>
          </form>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-primary" id='submit' onclick="$('#view_student_results form').submit()">View</button>
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
      </div>
      </div>
    </div>
  </div>

</body>
<?php include 'footer.php' ?>
<script>
  $('#view_result').click(function(){
    $('#view_student_results').modal('show')
  })
	$('#login-form').submit(function(e){
		e.preventDefault()
		$('#login-submit-btn').attr('disabled',true).html('Logging in...');
		if($(this).find('.alert-danger').length > 0 )
			$(this).find('.alert-danger').remove();
		$.ajax({
			url:'ajax.php?action=login',
			method:'POST',
			data:$(this).serialize(),
			error:err=>{
				console.log(err)
		$('#login-submit-btn').removeAttr('disabled').html('Login');

			},
			success:function(resp){
				if(resp == 1){
					location.href ='index.php?page=home';
				}else{
					$('#login-form').prepend('<div class="alert alert-danger">Username or password is incorrect.</div>')
					$('#login-submit-btn').removeAttr('disabled').html('Login');
				}
			}
		})
	})
  $('#vsr-frm').submit(function(e){
    e.preventDefault()
   start_load()
    if($(this).find('.alert-danger').length > 0 )
      $(this).find('.alert-danger').remove();
    $.ajax({
      url:'ajax.php?action=login2',
      method:'POST',
      data:$(this).serialize(),
      error:err=>{
        console.log(err)
        end_load()
      },
      success:function(resp){
        if(resp == 1){
          location.href ='student_results.php';
        }else{
          $('#login-form').prepend('<div class="alert alert-danger">Student ID # is incorrect.</div>')
           end_load()
        }
      }
    })
  })
	$('.number').on('input keyup keypress',function(){
        var val = $(this).val()
        val = val.replace(/[^0-9 \,]/, '');
        val = val.toLocaleString('en-US')
        $(this).val(val)
    })
</script>	
</html>