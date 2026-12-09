plugins {
    id("com.android.application")
}

android {
    namespace = "com.amigosecreto.smsbridge"
    compileSdk = 36

    defaultConfig {
        applicationId = "com.amigosecreto.smsbridge"
        minSdk = 26
        targetSdk = 36
        versionCode = 1
        versionName = "1.0.0"
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    buildTypes {
        release {
            signingConfig = signingConfigs.getByName("debug")
        }
    }
}
