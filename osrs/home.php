<?php include('db_connect.php') ?>
<?php
$totalStudents = 0;
$totalClasses = 0;
$totalSubjects = 0;
$totalResults = 0;

if ($conn instanceof mysqli) {
    $q = $conn->query("SELECT * FROM students");
    $totalStudents = ($q && $q instanceof mysqli_result) ? $q->num_rows : 0;

    $q = $conn->query("SELECT * FROM classes");
    $totalClasses = ($q && $q instanceof mysqli_result) ? $q->num_rows : 0;

    $q = $conn->query("SELECT * FROM subjects");
    $totalSubjects = ($q && $q instanceof mysqli_result) ? $q->num_rows : 0;

    $q = $conn->query("SELECT * FROM results");
    $totalResults = ($q && $q instanceof mysqli_result) ? $q->num_rows : 0;
}
?>
<!-- Info boxes -->
<?php if(($_SESSION['login_type'] ?? 0) == 1): ?>
        <div class="osrs-hero d-flex flex-wrap justify-content-between align-items-center">
          <div class="mb-2 mb-md-0">
            <h3 class="font-weight-bold mb-1">
              <i class="fas fa-graduation-cap mr-2"></i>Welcome back, <?php echo htmlspecialchars(ucwords($_SESSION['login_name'] ?? 'Administrator')) ?>!
            </h3>
            <p class="mb-0" style="opacity: 0.9;">
              Manage classes, subjects, student profiles, and published exam results from one place.
            </p>
          </div>
          <div class="d-flex flex-wrap" style="gap: 8px;">
            <a href="./index.php?page=new_student" class="btn btn-sm btn-hero px-3 py-2">
              <i class="fas fa-user-plus mr-1"></i> Add Student
            </a>
            <a href="./index.php?page=new_result" class="btn btn-sm btn-hero px-3 py-2">
              <i class="fas fa-plus-circle mr-1"></i> Add Result
            </a>
            <a href="./index.php?page=results" class="btn btn-sm btn-hero px-3 py-2">
              <i class="fas fa-file-alt mr-1"></i> View Results
            </a>
          </div>
        </div>

        <div class="row">
          <div class="col-12 col-sm-6 col-md-3 mb-3">
            <div class="info-box">
              <span class="info-box-icon bg-grad-teal elevation-1"><i class="fas fa-users"></i></span>
              <div class="info-box-content">
                <span class="info-box-text">Total Students</span>
                <span class="info-box-number"><?php echo $totalStudents; ?></span>
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-md-3 mb-3">
            <div class="info-box">
              <span class="info-box-icon bg-grad-blue elevation-1"><i class="fas fa-th-list"></i></span>
              <div class="info-box-content">
                <span class="info-box-text">Total Classes</span>
                <span class="info-box-number"><?php echo $totalClasses; ?></span>
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-md-3 mb-3">
            <div class="info-box">
              <span class="info-box-icon bg-grad-indigo elevation-1"><i class="fas fa-book"></i></span>
              <div class="info-box-content">
                <span class="info-box-text">Total Subjects</span>
                <span class="info-box-number"><?php echo $totalSubjects; ?></span>
              </div>
            </div>
          </div>
          <div class="col-12 col-sm-6 col-md-3 mb-3">
            <div class="info-box">
              <span class="info-box-icon bg-grad-amber elevation-1"><i class="fas fa-award"></i></span>
              <div class="info-box-content">
                <span class="info-box-text">Published Results</span>
                <span class="info-box-number"><?php echo $totalResults; ?></span>
              </div>
            </div>
          </div>
        </div>

        <div class="row mt-2">
          <div class="col-lg-8 mb-3">
            <div class="card card-outline card-primary">
              <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title font-weight-bold mb-0"><i class="fas fa-chart-line text-primary mr-2"></i>Recent Published Results</h3>
                <a href="./index.php?page=results" class="btn btn-sm btn-outline-primary ml-auto">View All</a>
              </div>
              <div class="card-body p-0">
                <div class="table-responsive">
                  <table class="table table-hover mb-0">
                    <thead class="thead-light">
                      <tr>
                        <th>Student ID</th>
                        <th>Student Name</th>
                        <th>Class</th>
                        <th class="text-center">Average (%)</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php
                      $recent = ($conn instanceof mysqli)
                        ? $conn->query("SELECT r.*, concat(s.firstname,' ',s.middlename,' ',s.lastname) as name, s.student_code, concat(c.level,'-',c.section) as class FROM results r INNER JOIN classes c ON c.id = r.class_id INNER JOIN students s ON s.id = r.student_id ORDER BY r.date_created DESC LIMIT 5")
                        : false;
                      if ($recent && $recent instanceof mysqli_result && $recent->num_rows > 0):
                        while ($row = $recent->fetch_assoc()):
                      ?>
                      <tr>
                        <td><span class="badge badge-light border"><?php echo htmlspecialchars($row['student_code']) ?></span></td>
                        <td><strong><?php echo htmlspecialchars(ucwords($row['name'])) ?></strong></td>
                        <td><?php echo htmlspecialchars(ucwords($row['class'])) ?></td>
                        <td class="text-center"><span class="badge badge-success px-2 py-1"><?php echo htmlspecialchars($row['marks_percentage']) ?>%</span></td>
                      </tr>
                      <?php endwhile; else: ?>
                      <tr>
                        <td colspan="4" class="text-center text-muted py-4">No results published yet.</td>
                      </tr>
                      <?php endif; ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>

          <div class="col-lg-4 mb-3">
            <div class="card card-outline card-info">
              <div class="card-header">
                <h3 class="card-title font-weight-bold mb-0"><i class="fas fa-bolt text-info mr-2"></i>Quick Navigation</h3>
              </div>
              <div class="card-body">
                <div class="list-group list-group-flush">
                  <a href="./index.php?page=classes" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-th-list text-primary mr-2"></i>Manage Classes</span>
                    <span class="badge badge-primary badge-pill"><?php echo $totalClasses; ?></span>
                  </a>
                  <a href="./index.php?page=subjects" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-book text-indigo mr-2"></i>Manage Subjects</span>
                    <span class="badge badge-info badge-pill"><?php echo $totalSubjects; ?></span>
                  </a>
                  <a href="./index.php?page=student_list" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-users text-teal mr-2"></i>Student Directory</span>
                    <span class="badge badge-success badge-pill"><?php echo $totalStudents; ?></span>
                  </a>
                  <a href="./index.php?page=results" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-file-alt text-warning mr-2"></i>Manage Results</span>
                    <span class="badge badge-warning badge-pill"><?php echo $totalResults; ?></span>
                  </a>
                </div>
              </div>
            </div>
          </div>
        </div>

<?php else: ?>
	 <div class="col-12">
          <div class="card">
          	<div class="card-body">
          		Welcome <?php echo htmlspecialchars($_SESSION['login_name'] ?? 'User') ?>!
          	</div>
          </div>
      </div>
          
<?php endif; ?>
