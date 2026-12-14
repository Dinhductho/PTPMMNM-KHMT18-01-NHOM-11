<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tạo &amp; Sửa Phụ Đề Tiếng Việt</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 600px;
            margin: 50px auto;
            text-align: center;
        }
        .box {
            border: 2px dashed #007bff;
            padding: 40px;
            border-radius: 10px;
        }
        button {
            background: #007bff;
            color: #fff;
            border: none;
            padding: 10px 20px;
            font-size: 16px;
            cursor: pointer;
            border-radius: 5px;
            margin-top: 15px;
        }
        #loading {
            display: none;
            color: #d9534f;
            font-weight: bold;
            margin-top: 15px;
        }
    </style>
</head>
<body>
    <h2>Tạo Phụ Đề Tiếng Việt Tự Động</h2>
    <div class="box">
        <form action="process.php" method="POST" enctype="multipart/form-data"
              onsubmit="document.getElementById('loading').style.display='block'">
            <input type="file" name="video"
                   accept="video/mp4,video/x-matroska,video/x-msvideo,video/quicktime,video/webm" required>
            <br>
            <button type="submit">Tải lên &amp; Tạo phụ đề</button>
        </form>
        <p id="loading">Đang phân tích âm thanh và dịch phụ đề, vui lòng chờ...</p>
    </div>
</body>
</html>
