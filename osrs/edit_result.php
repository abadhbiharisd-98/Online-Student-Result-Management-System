<?php
include 'db_connect.php';
$res = ($conn instanceof mysqli && isset($_GET['id'])) ? $conn->query("SELECT r.*,concat(s.firstname,' ',s.middlename,' ',s.lastname) as name,s.student_code,concat(c.level,'-',c.section) as class FROM results r inner join classes c on c.id = r.class_id inner join students s on s.id = r.student_id where r.id = ".intval($_GET['id'])) : false;
if($res && $res instanceof mysqli_result && $res->num_rows > 0){
	$qry = $res->fetch_array();
	if(is_array($qry)){
		foreach($qry as $k => $v){
			$$k = $v;
		}
	}
}
include 'new_result.php';
?>