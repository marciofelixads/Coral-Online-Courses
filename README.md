<h1 align="center">
  <br>
  CoralCursos - LMS Premium Platform
  <br>
</h1>

<h4 align="center">A high-performance Learning Management System (LMS) equipped with JWT protection, RBAC permission, and a custom built vanilla MVC Backend.</h4>

<p align="center">
  <a href="#overview">Overview</a> •
  <a href="#key-features">Key Features</a> •
  <a href="#technology-stack">Technology Stack</a> •
  <a href="#architecture">Architecture</a> •
  <a href="#installation">Installation</a>
</p>

<p align="center">
  <b>🌟 Live Demo:</b> <a href="https://www.coralcursos.com/" target="_blank">CoralCursos.com</a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/React-20232A?style=for-the-badge&logo=react&logoColor=61DAFB" />
  <img src="https://img.shields.io/badge/PHP-777BB4?style=for-the-badge&logo=php&logoColor=white" />
  <img src="https://img.shields.io/badge/MySQL-005C84?style=for-the-badge&logo=mysql&logoColor=white" />
  <img src="https://img.shields.io/badge/Tailwind_CSS-38B2AC?style=for-the-badge&logo=tailwind-css&logoColor=white" />
  <img src="https://img.shields.io/badge/JWT-black?style=for-the-badge&logo=JSON%20web%20tokens" />
</p>

## Overview

CoralCursos is an end-to-end e-learning platform architecture designed to deliver high-quality courses with maximum performance. The system operates autonomously with a compiled static React SPA frontend and a highly specialized JSON REST API built with Vanilla PHP.

The core of the application utilizes a custom MVC framework that connects directly to a relational Database, enforcing strict performance constraints without the bulk of traditional heavy frameworks.

## Key Features

- **🔐 Robust Security Flow**: Comprehensive RESTful architecture protected entirely by Bearer JSON Web Tokens (JWT).
- **👥 Role-Based Access Control (RBAC)**: Fine-grained authorizations segregating Administrators, Instructors, and Students flows.
- **📚 Modular Course Structure**: Intelligent breakdown into Courses, Modules, and diverse Lesson types (Video, Quiz, Text, Live).
- **📊 Real-time Progress Tracking**: Algorithmic position saving and percentage completion to pick up exactly where you left off.
- **⚙️ Dynamic Platform Settings**: Real-time white-label customization updating UI colors, titles, and branding instantly.

## 📸 Platform Gallery

<details>
<summary><b>Click to view Screenshots of the Platform</b></summary>
<br>

<p align="center">
  <img src="img/Screenshot_1.png" width="48%" />
  <img src="img/Screenshot_2.png" width="48%" />
</p>
<p align="center">
  <img src="img/Screenshot_3.png" width="48%" />
  <img src="img/Screenshot_4.png" width="48%" />
</p>
<p align="center">
  <img src="img/Screenshot_5.png" width="48%" />
  <img src="img/Screenshot_6.png" width="48%" />
</p>
<p align="center">
  <img src="img/Screenshot_7.png" width="48%" />
  <img src="img/Screenshot_8.png" width="48%" />
</p>
<p align="center">
  <img src="img/Screenshot_8_aluno1.png" width="48%" />
  <img src="img/Screenshot_8_aluno_5.png" width="48%" />
</p>

</details>

## Technology Stack

### Frontend & UI
- **React.js**: Single Page Application structure for lightning-fast routing.
- **Tailwind CSS**: Utility-first CSS modeling combined via raw CDN injection.
- **Vite/Webpack build**: Pre-compiled assets distribution for instantaneous loading without server-side rendering latency.

### Backend API
- **PHP 8.x**: 100% Vanilla modern PHP architecture.
- **Custom MVC Pattern**: Handmade Controllers, Models, and Routers for optimal performance.
- **MySQL / PostgreSQL**: Optimized relational database structure for complex inner joins and relations.
- **Firebase/PHP-JWT**: Stateless protocol implementation for authorization headers.

---

## Architecture Overview

The application follows a decoupled client-server model:

- **The Client (`/assets` + `index.html`)**: The compiled frontend application. To enhance runtime control, dynamic DOM injection scripts serve as Gatekeepers blocking unauthorized deep-linking immediately on the browser level.
- **The API (`/api`)**: Complete backend folder serving JSON resources. It includes dedicated Controllers (`AdminController.php`, `CourseController.php`, `ProgressController.php`) orchestrating requests against Models.

---

## Installation & Setup

1. **Clone the repository**
```bash
git clone https://github.com/marciofelixads/coralcursos.git
cd coralcursos
```

2. **Backend Configuration**
Navigate to the `api` root and install Composer dependencies (JWT, PHPMailer):
```bash
cd api
composer install
```

Copy the example environment variables file and update your database credentials:
```bash
cp .env.example .env
```
Provide the `JWT_SECRET` key to sign the application tokens securely.

3. **Database Preparation**
Ensure your local server (XAMPP / WAMP / Docker) is running.
Create a database (default `helofluxo_ead`) and import your initial structural dump.

4. **Serve the Application**
Since the frontend is already a compiled SPA, simply point the virtual host (Apache/Nginx) to the root directory.

---

## Best Practices Adopted

- **Stateless API Model**: Fully REST-compliant architecture where every request contains all the information needed using JWTs.
- **Zero-Dependency Core**: Opting out of massive PHP frameworks to guarantee execution times of <50ms per request.
- **Clean Repo Enforcement**: Explicitly ignoring caches, DB dumps, and sensitive `.env` files dynamically, proving production-ready hygiene.

## Developer

Built by **Marcio Felix**  
*Full Stack Software Engineer*  
📸 Instagram: [@marcio\_4589](https://instagram.com/marcio_4589)
