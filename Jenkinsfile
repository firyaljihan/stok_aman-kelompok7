pipeline {
    agent any

    environment {
        IMAGE_NAME             = 'rizqydharmawan/stokaman'
        DB_PASS_CREDENTIALS_ID = 'stokaman-db-password'
        DOCKER_CREDENTIALS_ID  = 'stokaman-dockerhub-credentials'
        TRIVY_BIN              = 'C:\\Users\\rizqy\\AppData\\Local\\Microsoft\\WinGet\\Packages\\AquaSecurity.Trivy_Microsoft.Winget.Source_8wekyb3d8bbwe\\trivy.exe'
        TRIVY_REPORT           = "trivy-report-build-${env.BUILD_NUMBER}.txt"
    }

    options {
        timestamps()
    }

    stages {
        stage('Checkout') {
            steps {
                checkout scm
            }
        }

        stage('Build Image') {
            steps {
                bat """
                    set DOCKER_BUILDKIT=0
                    docker build -t ${IMAGE_NAME}:${BUILD_NUMBER} -t ${IMAGE_NAME}:latest .
                """
            }
        }

        stage('Test') {
            steps {
                withCredentials([string(credentialsId: "${DB_PASS_CREDENTIALS_ID}", variable: 'DB_PASS')]) {
                    bat """
                        docker compose up -d --wait db
                        ping -n 11 127.0.0.1 >nul
                        docker exec -i -e MYSQL_PWD=%DB_PASS% stokaman-db mysql -uroot stokaman < database/schema.sql
                        docker exec -i -e MYSQL_PWD=%DB_PASS% stokaman-db mysql -uroot stokaman < database/seed.sql
                        docker run --rm --network stokaman-pipeline_default -e DB_HOST=db -e DB_DATABASE=stokaman -e DB_USERNAME=root -e DB_PASSWORD=%DB_PASS% ${IMAGE_NAME}:${BUILD_NUMBER} php tests/run_tests.php
                    """
                }
            }
        }

        stage('Security Scan (Trivy)') {
            steps {
                script {
                    def status = bat(
                        returnStatus: true,
                        script: """
                            "%TRIVY_BIN%" image --severity HIGH,CRITICAL --exit-code 1 --format table "${IMAGE_NAME}:${BUILD_NUMBER}" > "%TRIVY_REPORT%" 2>&1
                        """
                    )
                    if (status != 0) {
                        unstable("WARNING: Trivy menemukan kerentanan HIGH/CRITICAL atau gagal scan pada ${IMAGE_NAME}:${BUILD_NUMBER}. Cek artefak ${TRIVY_REPORT}.")
                    }
                }
            }
        }

        stage('Push to Docker Hub') {
            steps {
                withCredentials([usernamePassword(credentialsId: "${DOCKER_CREDENTIALS_ID}", usernameVariable: 'DOCKER_USER', passwordVariable: 'DOCKER_PASS')]) {
                    powershell '''
                        docker logout
                        $env:DOCKER_PASS | docker login -u $env:DOCKER_USER --password-stdin
                        if ($LASTEXITCODE -ne 0) { exit 1 }
                        docker push "$env:IMAGE_NAME:$env:BUILD_NUMBER"
                        if ($LASTEXITCODE -ne 0) { exit 1 }
                        docker push "$env:IMAGE_NAME:latest"
                        if ($LASTEXITCODE -ne 0) { exit 1 }
                    '''
                }
            }
        }

        stage('Deploy') {
            steps {
                bat """
                    docker compose pull app
                    docker compose up -d --remove-orphans
                """
            }
        }

        stage('Smoke Test') {
            steps {
                bat """
                    curl -f http://localhost:8000/health.php || curl -f http://localhost:8000/health
                """
            }
        }

        stage('Verify') {
            steps {
                bat """
                    docker compose ps
                """
            }
        }
    }

    post {
        always {
            archiveArtifacts artifacts: 'trivy-report-build-*.txt', allowEmptyArchive: true
            bat 'docker logout || exit 0'
        }
        unstable {
            echo "Pipeline StokAman build #${BUILD_NUMBER} UNSTABLE (ada temuan security scan / quality gate)."
        }
    }
}