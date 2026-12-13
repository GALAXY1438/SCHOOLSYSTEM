# School Resources Upload Guide

## Overview
The School Resources management system now supports both file uploads and URL links for all resource types.

## Features

### 1. File Upload Support
- **Videos**: Upload thumbnail images (JPG, PNG, GIF, WEBP)
- **Books**: Upload documents (PDF, DOC, DOCX, EPUB, TXT)
- **Gallery**: Upload photos (JPG, PNG, GIF, WEBP)
- **History**: Upload historical photos (JPG, PNG, GIF, WEBP)
- **Top Performers**: Upload student photos (JPG, PNG, GIF, WEBP)
- **Awards**: Upload trophy images and certificates (JPG, PNG, GIF, WEBP, PDF)

### 2. Flexible Input Options
- **Upload File**: Click the file input to browse and upload from your computer
- **Paste URL**: Alternatively, paste a direct URL to an existing online resource
- **Clear Button**: Remove uploaded file and start over

### 3. File Size Limits
- Maximum file size: 50MB per file
- Recommended sizes:
  - Images: Under 5MB for optimal loading
  - Documents: Under 20MB for faster downloads

### 4. Automatic Features
- **Auto-fill file size**: When uploading books, file size is automatically calculated
- **Image preview**: Uploaded images show a preview before saving
- **Progress indication**: Upload status is displayed during file transfer
- **Error handling**: Clear error messages if upload fails

## Usage Instructions

### Uploading a File
1. Navigate to the appropriate tab (Videos, Books, Gallery, etc.)
2. Fill in the required fields (Title, Description, etc.)
3. Click the file input button to select a file from your computer
4. Wait for the upload to complete (you'll see "Uploading..." message)
5. Once uploaded, the URL field will be automatically filled
6. Complete any remaining fields and click "Add" button

### Using a URL Instead
1. Skip the file upload input
2. Directly paste the URL in the URL input field
3. Complete other fields and submit

### Clearing an Upload
1. Click the "Clear" button (X icon) next to the file input
2. This will remove the uploaded file and clear the URL field
3. You can then upload a different file or paste a different URL

## File Storage
- All uploaded files are stored in: `sms/uploads/school_resources/`
- Files are renamed with unique identifiers to prevent conflicts
- Original filenames are preserved in the database for reference

## Security
- Only allowed file types can be uploaded
- PHP execution is disabled in the upload directory
- Directory listing is prevented
- File size limits prevent abuse

## Troubleshooting

### Upload Fails
- Check file size (must be under 50MB)
- Verify file type is allowed
- Ensure stable internet connection
- Check server upload limits in php.ini

### Image Not Showing
- Verify the file was uploaded successfully
- Check that the URL field contains the correct path
- Ensure the image file is not corrupted

### File Size Not Auto-Filling
- This feature only works for book uploads
- Ensure you're uploading to the Books tab
- The file must complete uploading first

## Best Practices
1. **Optimize images** before uploading (compress large files)
2. **Use descriptive filenames** for easier management
3. **Test URLs** before pasting to ensure they work
4. **Keep backups** of important files
5. **Use appropriate file formats**:
   - Photos: JPG or PNG
   - Documents: PDF for best compatibility
   - Certificates: PDF for professional appearance

## Admin Access
- Only Super Admin users can upload and manage resources
- Regular users (parents, students) can only view resources
- All uploads are logged for security

## Support
For technical issues or questions, contact your system administrator.
