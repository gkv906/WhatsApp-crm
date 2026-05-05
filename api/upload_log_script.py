import ftplib
import json

try:
    ftp = ftplib.FTP('193.203.162.242')
    ftp.login('u253503254.desi', 'Deva@1234')
    ftp.cwd('/domains/about.dtbrand.in/public_html/api')
    
    with open('C:/Users/win/.gemini/antigravity/scratch/api-admin-hub/php-backend/get_logs.php', 'wb') as f:
        f.write(b"<?php require 'db.php'; echo json_encode(db()->query('SELECT * FROM ai_logs ORDER BY created_at DESC LIMIT 10')->fetchAll(PDO::FETCH_ASSOC));")
        
    with open('C:/Users/win/.gemini/antigravity/scratch/api-admin-hub/php-backend/get_logs.php', 'rb') as f:
        ftp.storbinary('STOR get_logs.php', f)
        
    ftp.quit()
    print("Uploaded get_logs.php")
except Exception as e:
    print("FTP error:", e)
