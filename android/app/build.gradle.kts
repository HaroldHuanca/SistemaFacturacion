plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

android {
    namespace = "pe.tienda.caja"
    compileSdk = 36

    defaultConfig {
        applicationId = "pe.tienda.caja"
        minSdk = 29
        targetSdk = 36
        versionCode = 2
        versionName = "0.1.1"
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    sourceSets["main"].res.srcDir(layout.buildDirectory.dir("sonidoCaja"))
}

kotlin {
    compilerOptions {
        jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17)
    }
}

val copiarSonidoCaja by tasks.registering(Copy::class) {
    from(rootProject.file("../public/audio/error-caja.wav"))
    into(layout.buildDirectory.dir("sonidoCaja/raw"))
    rename { "error_caja.wav" }
}
tasks.named("preBuild") { dependsOn(copiarSonidoCaja) }

dependencies {
    implementation("androidx.activity:activity:1.11.0")
    implementation("com.squareup.retrofit2:retrofit:2.11.0")
    implementation("com.squareup.okhttp3:okhttp:4.12.0")
    implementation("com.journeyapps:zxing-android-embedded:4.3.0")
}
