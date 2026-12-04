import { i18n } from '@/i18n';

// Craft (category) names in each language, the same words the worker app
// uses (lib/l10n/translations.dart). The web showed "Tailoring" inside Tamil
// pages (QA 4 Dec 2026). A craft missing here shows its English name.
const craftNames: Record<string, Record<string, string>> = {
    "hinglish": {
        "Weaving": "Bunai",
        "Tailoring": "Silai",
        "AC & Appliance Repair": "AC & Appliance Repair",
        "Bunai / Knitting": "Bunai",
        "Kadhai / Embroidery": "Kadhai",
        "Painting & Coloring": "Chitrakari aur rangai",
        "Pottery / Handmade Pots": "Mitti ke bartan",
        "Wood Carving": "Lakdi ki nakkashi",
        "Basket / Cane Work": "Tokri / bent ka kaam",
        "Decorative Handicrafts": "Sajawati hastshilp",
        "Clay Work": "Mitti ka kaam",
        "Traditional / Artisan Crafts": "Paramparik hastkala",
        "Handmade Jewellery": "Haath ke bane gehne",
        "Handmade Bags / Accessories": "Haath ke bane bag / saaman",
        "Crochet": "Crochet",
        "Electrician": "Electrician"
    },
    "hi": {
        "Bunai / Knitting": "बुनाई",
        "Weaving": "कपड़ा बुनना",
        "Kadhai / Embroidery": "कढ़ाई",
        "Painting & Coloring": "चित्रकारी और रंगाई",
        "Pottery / Handmade Pots": "मिट्टी के बर्तन",
        "Wood Carving": "लकड़ी की नक्काशी",
        "Basket / Cane Work": "टोकरी / बेंत का काम",
        "Tailoring": "सिलाई",
        "Decorative Handicrafts": "सजावटी हस्तशिल्प",
        "Clay Work": "मिट्टी का काम",
        "Traditional / Artisan Crafts": "पारंपरिक हस्तकला",
        "Handmade Jewellery": "हाथ के बने आभूषण",
        "Handmade Bags / Accessories": "हाथ के बने बैग / सामान",
        "Crochet": "क्रोशिया",
        "Electrician": "इलेक्ट्रीशियन",
        "AC & Appliance Repair": "AC और उपकरण मरम्मत"
    },
    "ta": {
        "Bunai / Knitting": "பின்னல்",
        "Weaving": "நெசவு",
        "Kadhai / Embroidery": "எம்பிராய்டரி",
        "Painting & Coloring": "ஓவியம் மற்றும் வண்ணம்",
        "Pottery / Handmade Pots": "மண்பாண்டங்கள்",
        "Wood Carving": "மரச் செதுக்கல்",
        "Basket / Cane Work": "கூடை / பிரம்பு வேலை",
        "Tailoring": "தையல்",
        "Decorative Handicrafts": "அலங்காரக் கைவினை",
        "Clay Work": "களிமண் வேலை",
        "Traditional / Artisan Crafts": "பாரம்பரியக் கைவினை",
        "Handmade Jewellery": "கைவினை நகைகள்",
        "Handmade Bags / Accessories": "கைவினைப் பைகள் / அணிகலன்கள்",
        "Crochet": "கொக்கிப் பின்னல்",
        "Electrician": "மின்பணியாளர்"
    },
    "te": {
        "Bunai / Knitting": "అల్లిక",
        "Weaving": "నేత పని",
        "Kadhai / Embroidery": "ఎంబ్రాయిడరీ",
        "Painting & Coloring": "చిత్రలేఖనం మరియు రంగులు",
        "Pottery / Handmade Pots": "కుండల తయారీ",
        "Wood Carving": "చెక్క చెక్కడం",
        "Basket / Cane Work": "బుట్ట / బెత్తం పని",
        "Tailoring": "దర్జీ పని",
        "Decorative Handicrafts": "అలంకార హస్తకళలు",
        "Clay Work": "మట్టి పని",
        "Traditional / Artisan Crafts": "సాంప్రదాయ హస్తకళలు",
        "Handmade Jewellery": "చేతితో చేసిన ఆభరణాలు",
        "Handmade Bags / Accessories": "చేతితో చేసిన బ్యాగులు / వస్తువులు",
        "Crochet": "క్రోషే",
        "Electrician": "ఎలక్ట్రీషియన్"
    },
    "bn": {
        "Bunai / Knitting": "বুনন",
        "Weaving": "তাঁতের কাজ",
        "Kadhai / Embroidery": "সূচিশিল্প",
        "Painting & Coloring": "ছবি আঁকা ও রং",
        "Pottery / Handmade Pots": "মাটির পাত্র",
        "Wood Carving": "কাঠের খোদাই",
        "Basket / Cane Work": "ঝুড়ি / বেতের কাজ",
        "Tailoring": "দর্জির কাজ",
        "Decorative Handicrafts": "সাজের হস্তশিল্প",
        "Clay Work": "মাটির কাজ",
        "Traditional / Artisan Crafts": "ঐতিহ্যবাহী কারুশিল্প",
        "Handmade Jewellery": "হাতে তৈরি গয়না",
        "Handmade Bags / Accessories": "হাতে তৈরি ব্যাগ / সামগ্রী",
        "Crochet": "ক্রোশে",
        "Electrician": "ইলেকট্রিশিয়ান"
    },
    "mr": {
        "Bunai / Knitting": "विणकाम",
        "Weaving": "कापड विणणे",
        "Kadhai / Embroidery": "भरतकाम",
        "Painting & Coloring": "चित्रकला आणि रंगकाम",
        "Pottery / Handmade Pots": "मातीची भांडी",
        "Wood Carving": "लाकडी कोरीवकाम",
        "Basket / Cane Work": "टोपली / वेतकाम",
        "Tailoring": "शिवणकाम",
        "Decorative Handicrafts": "सजावटीच्या हस्तकला",
        "Clay Work": "मातीकाम",
        "Traditional / Artisan Crafts": "पारंपरिक हस्तकला",
        "Handmade Jewellery": "हाताने बनवलेले दागिने",
        "Handmade Bags / Accessories": "हाताने बनवलेल्या पिशव्या / वस्तू",
        "Crochet": "क्रोशे",
        "Electrician": "वीजतंत्री"
    },
    "gu": {
        "Bunai / Knitting": "ગૂંથણ",
        "Weaving": "વણાટ",
        "Kadhai / Embroidery": "ભરતકામ",
        "Painting & Coloring": "ચિત્રકામ અને રંગકામ",
        "Pottery / Handmade Pots": "માટીના વાસણ",
        "Wood Carving": "લાકડાની કોતરણી",
        "Basket / Cane Work": "ટોપલી / નેતરકામ",
        "Tailoring": "સિલાઈ",
        "Decorative Handicrafts": "સુશોભન હસ્તકલા",
        "Clay Work": "માટીકામ",
        "Traditional / Artisan Crafts": "પરંપરાગત હસ્તકલા",
        "Handmade Jewellery": "હાથબનાવટના ઘરેણાં",
        "Handmade Bags / Accessories": "હાથબનાવટની બેગ / એસેસરીઝ",
        "Crochet": "ક્રોશિયા",
        "Electrician": "ઇલેક્ટ્રિશિયન",
        "AC & Appliance Repair": "AC અને ઉપકરણ રિપેર"
    }
};

export function craftName(name: string | null | undefined, locale?: string): string {
    if (!name) {
        return '';
    }

    return craftNames[locale ?? String(i18n.global.locale.value)]?.[name] ?? name;
}
