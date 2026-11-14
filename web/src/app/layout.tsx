import type { Metadata, Viewport } from "next";
import { Suspense } from "react";
import { ConsentBanner } from "@/components/ConsentBanner";
import { Matomo } from "@/components/Matomo";
import { matomoConfig } from "@/lib/matomo";
import "./globals.css";

export const metadata: Metadata = {
  title: "Klatxt – KI, betrieben in Deutschland",
  description: "KI-Chat aus deutschen Rechenzentren.",
  robots: { index: false, follow: false },
  icons: { icon: "/favicon-32x32.png", apple: "/apple-touch-icon-180x180.png" },
};

export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
  themeColor: [
    { media: "(prefers-color-scheme: light)", color: "#faf8f5" },
    { media: "(prefers-color-scheme: dark)", color: "#151514" },
  ],
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  const matomo = matomoConfig();
  return (
    <html lang="de">
      <body>
        {children}
        {matomo && (
          <>
            <Suspense fallback={null}>
              <Matomo url={matomo.url} siteId={matomo.siteId} />
            </Suspense>
            <ConsentBanner />
          </>
        )}
      </body>
    </html>
  );
}
