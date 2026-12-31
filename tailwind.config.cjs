module.exports = {
    content: ['./templates/**/*.twig', './assets/**/*.js'],
    theme: {
        extend: {
            colors: {
                sand: '#FAF7F2',
                'sand-warm': '#F3EDE2',
                // Maritime Palette: Ostsee-Navy, Bernstein, Seegras
                terracotta: '#C97A40',
                'terracotta-dark': '#AD6A35',
                olive: '#2E5E5E',
                'olive-dark': '#24504F',
                coastal: '#1B365D',
                'coastal-light': '#51688B',
            },
            // Lokale Systemschriften statt Google Fonts:
            // keine Verbindung zu Google-Servern (DSGVO), schnellerer Seitenaufbau (SEO/Core Web Vitals)
            fontFamily: {
                serif: ['Georgia', '"Palatino Linotype"', '"Times New Roman"', 'serif'],
                sans: ['system-ui', '-apple-system', '"Segoe UI"', 'Roboto', '"Helvetica Neue"', 'Arial', 'sans-serif'],
            },
        },
    },
};
