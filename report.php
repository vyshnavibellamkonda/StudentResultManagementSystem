<?php
$id = isset($_GET['id']) ? trim($_GET['id']) : '';
$branch = isset($_GET['branch']) ? trim($_GET['branch']) : '';
$subject = isset($_GET['subject']) ? trim($_GET['subject']) : '';
$year = isset($_GET['year']) ? trim($_GET['year']) : '';
$student = null;
$subjectResults = array();
$reportError = '';

function get_result(\mysqli_stmt $statement)
{
    $rows = array();
    $statement->store_result();
    $metadata = $statement->result_metadata();
    $fields = array();
    $currentRow = array();
    $parameters = array();
    while ($field = $metadata->fetch_field()) {
        $fields[] = $field->name;
        $currentRow[$field->name] = null;
        $parameters[] = &$currentRow[$field->name];
    }

    call_user_func_array(array($statement, 'bind_result'), $parameters);
    while ($statement->fetch()) {
        $row = array();
        foreach ($fields as $field) {
            $row[$field] = $currentRow[$field];
        }
        $rows[] = $row;
    }
    return $rows;
}

function escape_html($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if ($id === '' || $branch === '' || $subject === '' || $year === '') {
    $reportError = 'Please provide a student, branch, academic year, and subject.';
} else {
    $con = mysqli_connect("localhost", "root", "", "srms");
    if (!$con) {
        $reportError = 'Unable to connect to the results database.';
    } else {
        $sql = "SELECT s.StudentName, s.StudentID, s.ClassID, SUM(m.Marks) AS TotalMarks
                FROM students AS s
                JOIN class AS c ON c.ClassID = s.ClassID
                JOIN marks AS m ON m.StudentID = s.StudentID AND m.ClassID = s.ClassID
                WHERE c.BranchName = ? AND c.AcademicYear = ? AND s.StudentID = ?
                GROUP BY s.StudentName, s.StudentID, s.ClassID";
        $query = $con->prepare($sql);
        if ($query) {
            $query->bind_param("sss", $branch, $year, $id);
            if ($query->execute()) {
                $students = get_result($query);
                if (count($students) > 0) {
                    $student = $students[0];
                }
            } else {
                $reportError = 'Unable to retrieve the student result.';
            }
            $query->close();
        } else {
            $reportError = 'Unable to prepare the student result query.';
        }

        if ($student !== null && $reportError === '') {
            $sql = "SELECT subj.SubjectName, m.Marks
                    FROM students AS s
                    JOIN class AS c ON c.ClassID = s.ClassID
                    JOIN marks AS m ON m.StudentID = s.StudentID AND m.ClassID = s.ClassID
                    JOIN subjects AS subj ON subj.SubjectID = m.SubjectID
                    WHERE c.BranchName = ? AND c.AcademicYear = ? AND s.StudentID = ?
                      AND subj.SubjectName = ?
                    ORDER BY subj.SubjectName";
            $query = $con->prepare($sql);
            if ($query) {
                $query->bind_param("ssss", $branch, $year, $id, $subject);
                if ($query->execute()) {
                    $subjectResults = get_result($query);
                } else {
                    $reportError = 'Unable to retrieve the selected subject result.';
                }
                $query->close();
            } else {
                $reportError = 'Unable to prepare the selected subject query.';
            }
        }

        $con->close();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
<script src="pdf.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.9.2/html2pdf.bundle.js"></script>
<style>
.center {
  margin-left: auto;
  margin-right: auto;
}
.centerx {
  margin-left: auto;
  margin-right: auto;
  display: block;
}
.btn {
  background-color: DodgerBlue;
  border: none;
  color: white;
  padding: 12px 30px;
  cursor: pointer;
  font-size: 20px;
}
.btn:hover {
  background-color: RoyalBlue;
}
</style>
</head>
<body id="invoice">
  <div class="header">
    <div class="image"><img src="img/v.png" class="centerx" height="150px" alt="School logo"></div>
  </div>
  <button class="btn" id="download"><i class="fa fa-download"></i> Download</button>

  <?php if ($reportError !== '') { ?>
    <p role="alert"><?php echo escape_html($reportError); ?></p>
  <?php } elseif ($student === null) { ?>
    <p>No result found for this student, branch, and academic year.</p>
  <?php } else { ?>
    <h1>Student Result</h1>
    <table border="1" class="center">
      <tr>
        <th>Student ID</th>
        <th>Student Name</th>
        <th>Class ID</th>
        <th>Total Marks</th>
      </tr>
      <tr>
        <td><?php echo escape_html($student['StudentID']); ?></td>
        <td><?php echo escape_html($student['StudentName']); ?></td>
        <td><?php echo escape_html($student['ClassID']); ?></td>
        <td><?php echo escape_html($student['TotalMarks']); ?></td>
      </tr>
    </table>

    <h2>Marks for <?php echo escape_html($subject); ?></h2>
    <?php if (count($subjectResults) === 0) { ?>
      <p>No marks found for this subject.</p>
    <?php } else { ?>
      <table border="1" class="center">
        <tr>
          <th>Subject Name</th>
          <th>Marks</th>
        </tr>
        <?php foreach ($subjectResults as $result) { ?>
          <tr>
            <td><?php echo escape_html($result['SubjectName']); ?></td>
            <td><?php echo escape_html($result['Marks']); ?></td>
          </tr>
        <?php } ?>
      </table>
    <?php } ?>
  <?php } ?>
</body>
</html>
