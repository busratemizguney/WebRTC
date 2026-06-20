<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IRC Chat - Giriş / Kayıt</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Arial', sans-serif; }
        body { background: #f0f2f5; display: flex; justify-content: center; align-items: center; height: 100vh; }
        .container { background: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); width: 100%; max-width: 400px; text-align: center; }
        h2 { margin-bottom: 20px; color: #333; }
        input { width: 100%; padding: 12px; margin: 10px 0; border: 1px solid #ccc; border-radius: 4px; font-size: 16px; }
        button { width: 100%; padding: 12px; background: #007bff; border: none; color: white; font-size: 16px; border-radius: 4px; cursor: pointer; font-weight: bold; }
        button:hover { background: #0056b3; }
        .toggle-link { margin-top: 15px; display: block; color: #007bff; text-decoration: none; cursor: pointer; font-size: 14px; }
        .error, .success { margin: 10px 0; padding: 10px; border-radius: 4px; font-size: 14px; display: none; }
        .error { background: #f8d7da; color: #721c24; }
        .success { background: #d4edda; color: #155724; }
    </style>
</head>
<body>

<div class="container">
    <h2 id="form-title">IRC Platformuna Giriş Yap</h2>
    
    <div id="error-box" class="error"></div>
    <div id="success-box" class="success"></div>

    <form id="auth-form">
        <input type="text" id="username" placeholder="Kullanıcı Adı" required>
        <input type="password" id="password" placeholder="Şifre" required>
        <button type="submit" id="submit-btn">Giriş Yap</button>
    </form>

    <span class="toggle-link" id="toggle-auth" onclick="toggleForm()">Hesabın yok mu? Kayıt Ol</span>
</div>

<script>
    let isLoginMode = true;
    const backendUrl = "http://localhost:5000/api/auth";

    function toggleForm() {
        isLoginMode = !isLoginMode;
        document.getElementById('form-title').innerText = isLoginMode ? "IRC Platformuna Giriş Yap" : "Yeni Hesap Oluştur";
        document.getElementById('submit-btn').innerText = isLoginMode ? "Giriş Yap" : "Kayıt Ol";
        document.getElementById('toggle-auth').innerText = isLoginMode ? "Hesabın yok mu? Kayıt Ol" : "Zaten hesabın var mı? Giriş Yap";
        document.getElementById('error-box').style.display = 'none';
        document.getElementById('success-box').style.display = 'none';
    }

    document.getElementById('auth-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        
        const username = document.getElementById('username').value;
        const password = document.getElementById('password').value;
        const errorBox = document.getElementById('error-box');
        const successBox = document.getElementById('success-box');

        errorBox.style.display = 'none';
        successBox.style.display = 'none';

        const endpoint = isLoginMode ? '/login' : '/register';

        try {
            const response = await fetch(backendUrl + endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ username, password })
            });

            const data = await response.json();

            if (!response.ok) {
                errorBox.innerText = data.error || "Bir hata oluştu.";
                errorBox.style.display = 'block';
            } else {
                if (isLoginMode) {
                    localStorage.setItem('user', JSON.stringify(data.user));
                    window.location.href = 'chat.php'; 
                } else {
                    successBox.innerText = "Kayıt başarılı! Şimdi giriş yapabilirsiniz.";
                    successBox.style.display = 'block';
                    toggleForm();
                }
            }
        } catch (err) {
            errorBox.innerText = "Backend sunucusuna bağlanılamadı! Sunucunun açık olduğundan emin olun.";
            errorBox.style.display = 'block';
        }
    });
</script>

</body>
</html>