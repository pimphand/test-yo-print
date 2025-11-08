<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>YoPrint - CSV Upload</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-gray-50 min-h-screen">
    <div class="container mx-auto px-4 py-8 max-w-6xl">
        <h1 class="text-3xl font-bold text-gray-900 mb-8">CSV File Upload</h1>

        <!-- Upload Area -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-8">
            <div id="upload-area"
                class="border-2 border-dashed border-gray-300 rounded-lg p-8 text-center hover:border-blue-500 transition-colors">
                <input type="file" id="file-input" accept=".csv,.txt" class="hidden">
                <div class="mb-4">
                    <svg class="mx-auto h-12 w-12 text-gray-400" stroke="currentColor" fill="none" viewBox="0 0 48 48">
                        <path
                            d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02"
                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </div>
                <p class="text-gray-600 mb-2">Select file or drag and drop</p>
                <p class="text-sm text-gray-500">CSV files only (Max 50MB)</p>
            </div>
            <!-- Progress Bar -->
            <div id="upload-progress" class="hidden mt-4">
                <div class="flex justify-between text-sm text-gray-600 mb-2">
                    <span id="upload-status">Uploading...</span>
                    <span id="upload-percentage">0%</span>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-2.5">
                    <div id="progress-bar" class="bg-blue-600 h-2.5 rounded-full transition-all duration-300"
                        style="width: 0%"></div>
                </div>
            </div>
            <button id="upload-btn"
                class="mt-4 bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition-colors disabled:bg-gray-400 disabled:cursor-not-allowed">
                Upload File
            </button>
        </div>

        <!-- Upload History Table -->
        <div class="bg-white rounded-lg shadow-md p-6">
            <h2 class="text-2xl font-semibold text-gray-900 mb-4">Upload History</h2>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100"
                                data-sort="created_at">
                                Time
                                <svg class="inline-block w-4 h-4 ml-1" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 15l7-7 7 7" />
                                </svg>
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100"
                                data-sort="filename">
                                File Name
                                <svg class="inline-block w-4 h-4 ml-1" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 15l7-7 7 7" />
                                </svg>
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer hover:bg-gray-100"
                                data-sort="status">
                                Status
                                <svg class="inline-block w-4 h-4 ml-1" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 15l7-7 7 7" />
                                </svg>
                            </th>
                        </tr>
                    </thead>
                    <tbody id="upload-history" class="bg-white divide-y divide-gray-200">
                        <tr>
                            <td colspan="3" class="px-6 py-4 text-center text-gray-500">Loading...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        let selectedFile = null;
        let sortBy = 'created_at';
        let sortOrder = 'desc';
        let pollingInterval = null;

        // CSRF token setup
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        // Upload area drag and drop
        const uploadArea = document.getElementById('upload-area');
        const fileInput = document.getElementById('file-input');
        const uploadBtn = document.getElementById('upload-btn');

        uploadArea.addEventListener('click', () => fileInput.click());
        uploadArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            uploadArea.classList.add('border-blue-500', 'bg-blue-50');
        });
        uploadArea.addEventListener('dragleave', () => {
            uploadArea.classList.remove('border-blue-500', 'bg-blue-50');
        });
        uploadArea.addEventListener('drop', (e) => {
            e.preventDefault();
            uploadArea.classList.remove('border-blue-500', 'bg-blue-50');
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                handleFileSelect(files[0]);
            }
        });

        fileInput.addEventListener('change', (e) => {
            if (e.target.files.length > 0) {
                handleFileSelect(e.target.files[0]);
            }
        });

        function handleFileSelect(file) {
            if (!file.name.match(/\.(csv|txt)$/i)) {
                alert('Please select a CSV file');
                return;
            }
            selectedFile = file;
            uploadArea.innerHTML = `
                <div class="mb-4">
                    <svg class="mx-auto h-12 w-12 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <p class="text-gray-700 font-medium">${file.name}</p>
                <p class="text-sm text-gray-500 mt-2">${(file.size / 1024 / 1024).toFixed(2)} MB</p>
            `;
        }

        uploadBtn.addEventListener('click', () => {
            if (!selectedFile) {
                alert('Please select a file first');
                return;
            }

            // Check file size (50MB = 50 * 1024 * 1024 bytes)
            const maxSize = 50 * 1024 * 1024;
            if (selectedFile.size > maxSize) {
                alert('File size exceeds 50MB limit. Please select a smaller file.');
                return;
            }

            const formData = new FormData();
            formData.append('file', selectedFile);

            uploadBtn.disabled = true;
            uploadBtn.textContent = 'Uploading...';

            // Show progress bar
            const progressDiv = document.getElementById('upload-progress');
            const progressBar = document.getElementById('progress-bar');
            const uploadPercentage = document.getElementById('upload-percentage');
            const uploadStatus = document.getElementById('upload-status');
            progressDiv.classList.remove('hidden');
            progressBar.style.width = '0%';
            uploadPercentage.textContent = '0%';
            uploadStatus.textContent = 'Uploading...';

            // Use XMLHttpRequest for progress tracking
            const xhr = new XMLHttpRequest();

            xhr.upload.addEventListener('progress', (e) => {
                if (e.lengthComputable) {
                    const percentComplete = (e.loaded / e.total) * 100;
                    progressBar.style.width = percentComplete + '%';
                    uploadPercentage.textContent = Math.round(percentComplete) + '%';
                    uploadStatus.textContent = `Uploading... ${(e.loaded / 1024 / 1024).toFixed(2)} MB / ${(e.total / 1024 / 1024).toFixed(2)} MB`;
                }
            });

            xhr.addEventListener('load', () => {
                if (xhr.status === 200) {
                    try {
                        const data = JSON.parse(xhr.responseText);
                        if (data.success) {
                            uploadStatus.textContent = 'Upload completed!';
                            progressBar.style.width = '100%';
                            uploadPercentage.textContent = '100%';

                            setTimeout(() => {
                                progressDiv.classList.add('hidden');
                                alert('File uploaded successfully! Processing will start in the background.');
                                selectedFile = null;
                                uploadArea.innerHTML = `
                                    <div class="mb-4">
                                        <svg class="mx-auto h-12 w-12 text-gray-400" stroke="currentColor" fill="none" viewBox="0 0 48 48">
                                            <path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </div>
                                    <p class="text-gray-600 mb-2">Select file or drag and drop</p>
                                    <p class="text-sm text-gray-500">CSV files only (Max 50MB)</p>
                                `;
                                fileInput.value = '';
                                loadUploadHistory();
                            }, 1000);
                        } else {
                            throw new Error(data.message || 'Upload failed');
                        }
                    } catch (error) {
                        uploadStatus.textContent = 'Upload failed';
                        alert('Upload failed: ' + (error.message || 'Unknown error'));
                        progressDiv.classList.add('hidden');
                    }
                } else {
                    let errorMessage = 'Upload failed';
                    try {
                        const errorData = JSON.parse(xhr.responseText);
                        errorMessage = errorData.message || errorMessage;
                    } catch (e) {
                        errorMessage = `Server error (${xhr.status})`;
                    }
                    uploadStatus.textContent = 'Upload failed';
                    alert(errorMessage);
                    progressDiv.classList.add('hidden');
                }
                uploadBtn.disabled = false;
                uploadBtn.textContent = 'Upload File';
            });

            xhr.addEventListener('error', () => {
                uploadStatus.textContent = 'Upload failed';
                alert('Network error occurred. Please check your connection and try again.');
                progressDiv.classList.add('hidden');
                uploadBtn.disabled = false;
                uploadBtn.textContent = 'Upload File';
            });

            xhr.addEventListener('abort', () => {
                uploadStatus.textContent = 'Upload cancelled';
                progressDiv.classList.add('hidden');
                uploadBtn.disabled = false;
                uploadBtn.textContent = 'Upload File';
            });

            xhr.open('POST', '/api/upload');
            xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);
            xhr.send(formData);
        });

        // Load upload history
        async function loadUploadHistory() {
            try {
                const response = await fetch(`/api/uploads?sort_by=${sortBy}&sort_order=${sortOrder}`);
                const data = await response.json();

                if (data.success) {
                    const tbody = document.getElementById('upload-history');
                    if (data.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="3" class="px-6 py-4 text-center text-gray-500">No uploads yet</td></tr>';
                        return;
                    }

                    tbody.innerHTML = data.data.map(upload => {
                        const statusColors = {
                            'pending': 'bg-yellow-100 text-yellow-800',
                            'processing': 'bg-blue-100 text-blue-800',
                            'completed': 'bg-green-100 text-green-800',
                            'failed': 'bg-red-100 text-red-800'
                        };

                        return `
                            <tr class="hover:bg-gray-50">
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    ${upload.time}<br>
                                    <span class="text-gray-500 text-xs">${upload.time_ago}</span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">${upload.filename}</td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full ${statusColors[upload.status] || 'bg-gray-100 text-gray-800'}">
                                        ${upload.status}
                                    </span>
                                    ${upload.status === 'processing' && upload.total_rows ? `
                                        <div class="mt-2 text-xs text-gray-500">
                                            Progress: ${upload.processed_rows || 0} / ${upload.total_rows} rows
                                        </div>
                                    ` : ''}
                                    ${upload.error_message ? `
                                        <div class="mt-2 text-xs text-red-600">
                                            Error: ${upload.error_message}
                                        </div>
                                    ` : ''}
                                </td>
                            </tr>
                        `;
                    }).join('');

                    // Check if any uploads are still processing
                    const hasProcessing = data.data.some(upload =>
                        upload.status === 'pending' || upload.status === 'processing'
                    );

                    if (hasProcessing && !pollingInterval) {
                        startPolling();
                    } else if (!hasProcessing && pollingInterval) {
                        stopPolling();
                    }
                }
            } catch (error) {
                console.error('Error loading upload history:', error);
            }
        }

        // Polling for real-time updates
        function startPolling() {
            if (pollingInterval) return;
            pollingInterval = setInterval(() => {
                loadUploadHistory();
            }, 3000); // Poll every 3 seconds
        }

        function stopPolling() {
            if (pollingInterval) {
                clearInterval(pollingInterval);
                pollingInterval = null;
            }
        }

        // Table sorting
        document.querySelectorAll('th[data-sort]').forEach(th => {
            th.addEventListener('click', () => {
                const newSortBy = th.getAttribute('data-sort');
                if (sortBy === newSortBy) {
                    sortOrder = sortOrder === 'asc' ? 'desc' : 'asc';
                } else {
                    sortBy = newSortBy;
                    sortOrder = 'desc';
                }
                loadUploadHistory();
            });
        });

        // Initial load
        loadUploadHistory();
        startPolling();
    </script>
</body>

</html>
