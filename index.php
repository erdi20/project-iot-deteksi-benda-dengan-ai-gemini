<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Analisis IoT dengan Gemini</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-gray-100 min-h-screen flex flex-col items-center py-10 font-sans">
    <div class="w-full max-w-2xl px-4">
        <header class="mb-10 text-center">
            <h1 class="text-3xl font-bold text-gray-800 mb-2">Analisis Data Gerakan Sensor</h1>
            <p class="text-gray-600">Gunakan AI Gemini untuk menganalisis data dari sensor IoT Anda.</p>
        </header>

        <main class="bg-white rounded-xl shadow-lg p-6 mb-8 border border-gray-200">
            <form id="analysisForm" class="space-y-6">
                <div>
                    <label for="user_prompt" class="block text-sm font-medium text-gray-700 mb-1">
                        <i class="fas fa-question-circle mr-1 text-blue-500"></i>
                        Masukkan Pertanyaan Analisis Anda:
                    </label>
                    <input 
                        type="text" 
                        id="user_prompt" 
                        name="user_prompt" 
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition"
                        placeholder="Contoh: Berapa banyak deteksi gerakan dalam 5 menit terakhir?" 
                        required
                    >
                </div>
                <button 
                    type="submit" 
                    class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 px-4 rounded-lg shadow transition duration-200 flex items-center justify-center gap-2"
                >
                    <i class="fas fa-rocket"></i>
                    Analisis Data
                </button>
            </form>
        </main>

        <section class="bg-white rounded-xl shadow-lg p-6 border border-gray-200">
            <h2 class="text-xl font-semibold text-gray-800 mb-4 flex items-center gap-2">
                <i class="fas fa-chart-bar text-green-500"></i>
                Hasil Analisis:
            </h2>
            <div 
                id="resultOutput" 
                class="p-4 bg-gray-50 border border-gray-300 rounded-lg text-gray-700 min-h-[60px]"
            >
                Menunggu perintah...
            </div>
        </section>

        <footer class="mt-10 text-center text-gray-500 text-sm">
            <p>&copy; 2025 Dashboard IoT. Ditenagai oleh AI Gemini.</p>
        </footer>
    </div>

    <script>
    document.getElementById('analysisForm').onsubmit = function(e) {
        e.preventDefault();
        const prompt = document.getElementById('user_prompt').value;
        const resultDiv = document.getElementById('resultOutput');
        
        // Tampilkan pesan loading
        resultDiv.innerHTML = '<div class="flex items-center gap-2 text-blue-600"><i class="fas fa-spinner fa-spin"></i> Memproses data dan memanggil Gemini...</div>';

        fetch('api_handler.php', { // Panggil skrip backend
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'prompt=' + encodeURIComponent(prompt)
        })
        .then(response => response.text())
        .then(data => {
            // Tampilkan hasil mentah dari Gemini
            resultDiv.innerHTML = '<div class="flex items-start gap-2"><i class="fas fa-robot text-blue-500 mt-0.5"></i><div><strong>Gemini Menjawab:</strong> ' + data + '</div></div>';
        })
        .catch(error => {
            resultDiv.innerHTML = '<div class="flex items-center gap-2 text-red-600"><i class="fas fa-exclamation-triangle"></i> Terjadi kesalahan: ' + error + '</div>';
        });
    };
    </script>
</body>
</html>