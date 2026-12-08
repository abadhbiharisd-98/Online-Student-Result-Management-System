<?php
include 'db_connect.php';
$res = ($conn instanceof mysqli && isset($_GET['id'])) ? $conn->query("SELECT * FROM students where id = ".intval($_GET['id'])) : false;
if($res && $res instanceof mysqli_result && $res->num_rows > 0){
	$qry = $res->fetch_array();
	if(is_array($qry)){
		foreach($qry as $k => $v){
			$$k = $v;
		}
	}
}
include 'new_student.php';
?>