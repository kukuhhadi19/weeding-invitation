use laravel::config::Section;

#[derive(Debug, Clone, Section)]
pub struct MidtransConfig {
    #[env("MIDTRANS_MERCHANT_ID")]
    pub merchant_id: Option<String>,
    #[env("MIDTRANS_CLIENT_KEY")]
    pub client_key: Option<String>,
    #[env("MIDTRANS_SERVER_KEY")]
    pub server_key: Option<String>,
    #[env("MIDTRANS_IS_PRODUCTION", default = false)]
    pub is_production: bool,
    #[env("MIDTRANS_IS_3DS", default = true)]
    pub is_3ds: bool,
}

impl MidtransConfig {
    pub fn is_configured(&self) -> bool {
        self.server_key.as_deref().is_some_and(|key| !key.trim().is_empty())
            && self.client_key.as_deref().is_some_and(|key| !key.trim().is_empty())
    }

    pub fn snap_api_url(&self) -> &'static str {
        if self.is_production {
            "https://app.midtrans.com/snap/v1/transactions"
        } else {
            "https://app.sandbox.midtrans.com/snap/v1/transactions"
        }
    }

    pub fn snap_js_url(&self) -> &'static str {
        if self.is_production {
            "https://app.midtrans.com/snap/snap.js"
        } else {
            "https://app.sandbox.midtrans.com/snap/snap.js"
        }
    }
}
