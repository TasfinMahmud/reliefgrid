"""
Training text for the complaint-triage model (Feature 10) – used by train.py only.

No labelled camp complaints exist, so the training set is built from three sources:

1. data/complaints.csv – complaints written by the team in Bangla, English and romanised Bangla, plus the
   seeded demo complaints with the reviewers' final category. Reviewers' corrections exported from the
   application are appended there.
2. generated() below – sentences assembled from an aligned three-language vocabulary of the things people
   complain about (items × what was wrong with them, facilities × problems, who × what they did …).
   The combinations give the classifier the breadth of wording the hand-written set is too small to cover.
3. augment() – light variations of the written complaints (greetings, block mentions, missing
   punctuation, common romanised spellings, typos).

Every tuple is (English, Bangla, romanised Bangla); index 0, 1, 2 below.
"""
from __future__ import annotations

import random
import re

LANGS = ("en", "bn", "ro")

# ---------------------------------------------------------------------------
# Assistance quality / quantity
# ---------------------------------------------------------------------------
ITEMS = [
    ("rice", "চাল", "chal"), ("lentils", "ডাল", "dal"), ("cooking oil", "তেল", "tel"), ("salt", "লবণ", "lobon"),
    ("sugar", "চিনি", "chini"), ("flour", "আটা", "atta"), ("soap", "সাবান", "shaban"), ("blankets", "কম্বল", "kombol"),
    ("sleeping mat", "মাদুর", "madur"), ("mosquito net", "মশারি", "moshari"), ("biscuits", "বিস্কুট", "biscuit"),
    ("baby food", "শিশুর খাবার", "bachchar khabar"), ("kitchen set", "রান্নার সেট", "rannar set"),
    ("gas cylinder", "গ্যাস সিলিন্ডার", "gas cylinder"), ("clothes", "কাপড়", "kapor"), ("hygiene kit", "হাইজিন কিট", "hygiene kit"),
    ("ration", "রেশন", "ration"), ("food packet", "খাবারের প্যাকেট", "khabar er packet"), ("onions", "পেঁয়াজ", "peyaj"),
    ("potatoes", "আলু", "alu"), ("bucket", "বালতি", "balti"), ("dry fish", "শুঁটকি", "shutki"), ("milk powder", "গুঁড়া দুধ", "gura dudh"),
]
ITEM_PROBLEMS = [
    ("was rotten", "পচা ছিল", "pocha chilo"), ("was expired", "মেয়াদ শেষ ছিল", "meyad shesh chilo"),
    ("was less than we should get", "প্রাপ্যের চেয়ে কম দিয়েছে", "prappor cheye kom diyeche"), ("had insects in it", "পোকা ছিল", "poka chilo"),
    ("was wet and spoiled", "ভিজে নষ্ট হয়ে গেছে", "bhije noshto hoye geche"), ("was torn", "ছেঁড়া ছিল", "chhera chilo"),
    ("was broken", "ভাঙা ছিল", "bhanga chilo"), ("was missing from the package", "প্যাকেটে ছিল না", "packet e chilo na"),
    ("is of very bad quality", "মান খুব খারাপ", "man khub kharap"), ("smelled bad", "দুর্গন্ধ ছিল", "durgondho chilo"),
    ("is not enough for our family", "আমাদের পরিবারের জন্য যথেষ্ট নয়", "amader poribarer jonno jotheshto noy"),
    ("was half the weight", "ওজনে অর্ধেক ছিল", "ojone ordhek chilo"), ("was too small", "খুব ছোট ছিল", "khub choto chilo"),
    ("was dirty", "নোংরা ছিল", "nongra chilo"), ("cannot be eaten", "খাওয়া যায় না", "khaoa jay na"),
    ("was already opened", "আগে থেকেই খোলা ছিল", "age thekei khola chilo"),
]
ITEM_FRAMES = [
    ("The {a} we received {b}.", "আমরা যে {a} পেয়েছি তা {b}।", "Amra je {a} peyechi ta {b}."),
    ("This month the {a} {b}.", "এবারের {a} {b}।", "Ebar er {a} {b}."),
    ("The {a} given at the last distribution {b}.", "গত বিতরণের {a} {b}।", "Goto bitoroner {a} {b}."),
    ("Our {a} {b}, please check.", "{a} {b}, দয়া করে দেখুন।", "{a} {b}, doya kore dekhun."),
]

# ---------------------------------------------------------------------------
# Exclusion from assistance
# ---------------------------------------------------------------------------
EXCLUSION = [
    ("my name is not on the list", "আমার নাম তালিকায় নেই", "amar nam talikay nai"),
    ("my card was rejected at the counter", "কাউন্টারে আমার কার্ড বাতিল বলেছে", "counter e amar card batil boleche"),
    ("we are not registered yet", "আমাদের এখনো নিবন্ধন হয়নি", "amader ekhono nibondhon hoy nai"),
    ("my token does not work", "আমার টোকেন কাজ করে না", "amar token kaj kore na"),
    ("our family was left out of the distribution", "আমাদের পরিবার বিতরণ থেকে বাদ পড়েছে", "amader poribar bitoron theke bad poreche"),
    ("I did not receive my ration", "আমি রেশন পাইনি", "ami ration pai nai"),
    ("they refused to give us anything", "আমাদের কিছু দিতে অস্বীকার করেছে", "amader kichu dite oshikar koreche"),
    ("my household was removed from the system", "আমার পরিবারকে সিস্টেম থেকে বাদ দিয়েছে", "amar poribar ke system theke bad diyeche"),
    ("I lost my card and cannot get a new one", "কার্ড হারিয়ে ফেলেছি, নতুন কার্ড পাচ্ছি না", "card hariye felechi, notun card pacchi na"),
    ("we were skipped again", "আমাদের আবার বাদ দেওয়া হয়েছে", "amader abar bad deoa hoyeche"),
    ("our voucher was not issued", "আমাদের ভাউচার দেওয়া হয়নি", "amader voucher deoa hoy nai"),
    ("the new family member is not added to our card", "নতুন সদস্যের নাম কার্ডে ওঠেনি", "notun shodosher nam card e othe nai"),
    ("they say we are not entitled", "বলছে আমরা পাওয়ার যোগ্য নই", "bolche amra paoar joggo noi"),
    ("our registration is still pending", "আমাদের নিবন্ধন এখনো ঝুলে আছে", "amader nibondhon ekhono jhule ache"),
    ("nobody has put us on the distribution list", "কেউ আমাদের বিতরণ তালিকায় তোলেনি", "keu amader bitoron talikay tole nai"),
    ("I was sent away with empty hands", "আমাকে খালি হাতে ফিরিয়ে দিয়েছে", "amake khali hate firiye diyeche"),
]
EXCLUSION_CONTEXT = [
    ("Since last month", "গত মাস থেকে", "Goto mash theke"), ("For two weeks", "দুই সপ্তাহ ধরে", "Dui shoptaho dhore"),
    ("At the distribution point", "বিতরণ কেন্দ্রে", "Bitoron kendre"), ("After we moved to another block", "অন্য ব্লকে আসার পর থেকে", "Onno block e ashar por theke"),
    ("Although we are eligible", "আমরা যোগ্য হওয়া সত্ত্বেও", "Amra joggo hoyeo"), ("Again this cycle", "এই চক্রেও আবার", "Ei chokreo abar"),
    ("", "", ""), ("", "", ""),
]

# ---------------------------------------------------------------------------
# Shelter
# ---------------------------------------------------------------------------
SHELTER_PARTS = [
    ("roof", "ছাদ", "chad"), ("roof of our shelter", "ঘরের চাল", "ghorer chal"), ("wall", "দেয়াল", "deyal"), ("floor", "মেঝে", "mejhe"),
    ("door", "দরজা", "dorja"), ("tarpaulin", "ত্রিপল", "tripol"), ("bamboo frame", "বাঁশের কাঠামো", "basher kathamo"), ("fence", "বেড়া", "bera"),
    ("plastic sheet", "পলিথিন", "polithin"), ("kitchen corner", "রান্নার জায়গা", "rannar jayga"), ("window", "জানালা", "janala"),
    ("bamboo pole", "বাঁশের খুঁটি", "basher khuti"),
]
SHELTER_DAMAGE = [
    ("is leaking", "দিয়ে পানি পড়ে", "diye pani pore"), ("is broken", "ভেঙে গেছে", "bhenge geche"), ("has a big hole", "বড় ফুটো হয়েছে", "boro futo hoyeche"),
    ("was blown away by the storm", "ঝড়ে উড়ে গেছে", "jhore ure geche"), ("is cracked", "ফেটে গেছে", "fete geche"),
    ("needs repair", "মেরামত দরকার", "meramot dorkar"), ("is rotting", "পচে যাচ্ছে", "poche jacche"),
    ("fell down in the rain", "বৃষ্টিতে পড়ে গেছে", "brishtite pore geche"), ("was damaged by the landslide", "ভূমিধসে নষ্ট হয়েছে", "bhumidhoshe noshto hoyeche"),
    ("is under water", "পানিতে ডুবে গেছে", "panite dube geche"), ("is about to fall", "যেকোনো সময় পড়ে যাবে", "jekono shomoy pore jabe"),
]
SHELTER_FRAMES = [
    ("The {a} of our shelter {b}.", "আমাদের ঘরের {a} {b}।", "Amader ghorer {a} {b}."),
    ("Our {a} {b} and nobody came to fix it.", "{a} {b}, কেউ ঠিক করতে আসেনি।", "{a} {b}, keu thik korte ashe nai."),
    ("Since the storm the {a} {b}.", "ঝড়ের পর থেকে {a} {b}।", "Jhorer por theke {a} {b}."),
    ("Our shelter cannot be lived in, the {a} {b}.", "ঘরে থাকা যাচ্ছে না, {a} {b}।", "Ghore thaka jacche na, {a} {b}."),
]

# ---------------------------------------------------------------------------
# WASH, health and other services
# ---------------------------------------------------------------------------
FACILITIES = [
    ("water point", "পানির কল", "panir kol"), ("tube well", "নলকূপ", "nolkup"), ("hand pump", "চাপকল", "chapkol"), ("latrine", "ল্যাট্রিন", "latrine"),
    ("toilet", "টয়লেট", "toilet"), ("bathing space", "গোসলখানা", "gosolkhana"), ("drain", "নালা", "nala"), ("clinic", "ক্লিনিক", "clinic"),
    ("health post", "স্বাস্থ্যকেন্দ্র", "shasthokendro"), ("school", "স্কুল", "school"), ("learning centre", "শিক্ষাকেন্দ্র", "shikkhakendro"),
    ("street light", "রাস্তার বাতি", "rastar bati"), ("garbage pit", "ময়লার গর্ত", "moylar gorto"), ("handwashing station", "হাত ধোয়ার জায়গা", "hat dhoar jayga"),
    ("water tank", "পানির ট্যাংক", "panir tank"), ("solar lamp", "সোলার বাতি", "solar bati"),
]
FACILITY_PROBLEMS = [
    ("is not working", "কাজ করছে না", "kaj korche na"), ("has been broken for days", "কয়েকদিন ধরে নষ্ট", "koyekdin dhore noshto"),
    ("is blocked", "বন্ধ হয়ে আছে", "bondho hoye ache"), ("is full and smells", "ভরে গেছে, দুর্গন্ধ", "bhore geche, durgondho"),
    ("is too far from our block", "আমাদের ব্লক থেকে অনেক দূরে", "amader block theke onek dure"), ("is closed most days", "বেশিরভাগ দিন বন্ধ থাকে", "beshirbhag din bondho thake"),
    ("is very dirty", "খুব নোংরা", "khub nongra"), ("has not been cleaned", "পরিষ্কার করা হয়নি", "porishkar kora hoy nai"),
    ("is not enough for so many families", "এত পরিবারের জন্য যথেষ্ট নয়", "eto poribarer jonno jotheshto noy"),
    ("has not been repaired", "মেরামত করা হয়নি", "meramot kora hoy nai"),
]
SERVICE_CLAUSES = [
    ("there is no doctor at the clinic", "ক্লিনিকে ডাক্তার নেই", "clinic e daktar nai"), ("medicine is not available", "ওষুধ পাওয়া যায় না", "oshudh paoa jay na"),
    ("the teacher does not come to the school", "শিক্ষক স্কুলে আসেন না", "shikkhok school e ashen na"), ("garbage is not collected", "ময়লা নেওয়া হয় না", "moyla neoa hoy na"),
    ("we have to wait hours for water", "পানির জন্য ঘণ্টার পর ঘণ্টা অপেক্ষা করতে হয়", "panir jonno ghontar por ghonta opekkha korte hoy"),
    ("the water is dirty", "পানি নোংরা", "pani nongra"), ("no ambulance came", "অ্যাম্বুলেন্স আসেনি", "ambulance ashe nai"),
    ("children are getting sick from the water", "পানি খেয়ে বাচ্চারা অসুস্থ হচ্ছে", "pani kheye bachchara osustho hocche"),
    ("there is no water in our block", "আমাদের ব্লকে পানি নেই", "amader block e pani nai"), ("the health worker never visits", "স্বাস্থ্যকর্মী কখনো আসে না", "shasthokormi kokhono ashe na"),
    ("mosquitoes are everywhere and nobody sprays", "চারদিকে মশা, কেউ স্প্রে করে না", "chardike mosha, keu spray kore na"),
    ("the latrines are not emptied", "ল্যাট্রিন খালি করা হয় না", "latrine khali kora hoy na"),
]
FACILITY_FRAMES = [
    ("The {a} in our block {b}.", "আমাদের ব্লকের {a} {b}।", "Amader block er {a} {b}."),
    ("The {a} near our shelter {b}.", "আমাদের ঘরের কাছের {a} {b}।", "Amader ghorer kacher {a} {b}."),
    ("For a week the {a} {b}.", "এক সপ্তাহ ধরে {a} {b}।", "Ek shoptaho dhore {a} {b}."),
]

# ---------------------------------------------------------------------------
# Staff conduct
# ---------------------------------------------------------------------------
ACTORS = [
    ("volunteer", "ভলান্টিয়ার", "volunteer"), ("staff member", "কর্মী", "kormi"), ("officer", "অফিসার", "officer"), ("guard", "গার্ড", "guard"),
    ("majhi", "মাঝি", "majhi"), ("distribution worker", "বিতরণের লোক", "bitoroner lok"), ("clerk at the counter", "কাউন্টারের লোক", "counter er lok"),
    ("supervisor", "সুপারভাইজার", "supervisor"), ("nurse", "নার্স", "nurse"), ("teacher", "শিক্ষক", "shikkhok"), ("health worker", "স্বাস্থ্যকর্মী", "shasthokormi"),
]
MISCONDUCT = [
    ("asked me for money", "আমার কাছে টাকা চেয়েছে", "amar kache taka cheyeche", "high"), ("demanded a bribe", "ঘুষ দাবি করেছে", "ghush dabi koreche", "high"),
    ("shouted at us", "আমাদের উপর চিৎকার করেছে", "amader upor chitkar koreche", "high"), ("insulted my family", "আমার পরিবারকে অপমান করেছে", "amar poribar ke opoman koreche", "high"),
    ("gives more to his relatives", "নিজের আত্মীয়দের বেশি দেয়", "nijer attioder beshi dey", "high"),
    ("took part of our ration", "আমাদের রেশনের ভাগ নিয়ে নিয়েছে", "amader rationer bhag niye niyeche", "high"),
    ("refused to serve us", "আমাদের কাজ করে দিতে অস্বীকার করেছে", "amader kaj kore dite oshikar koreche", "high"),
    ("behaved very badly with us", "আমাদের সাথে খুব খারাপ ব্যবহার করেছে", "amader shathe khub kharap bebohar koreche", "high"),
    ("threatened to cut my name", "নাম কেটে দেওয়ার ভয় দেখিয়েছে", "nam kete deoar bhoy dekhiyeche", "high"),
    ("sells relief goods", "ত্রাণের মাল বিক্রি করে", "traner mal bikri kore", "high"), ("pushed an old woman", "এক বৃদ্ধাকে ধাক্কা দিয়েছে", "ek briddhake dhakka diyeche", "high"),
    ("touched a girl in a bad way", "একটি মেয়ের গায়ে হাত দিয়েছে", "ekti meyer gaye hat diyeche", "critical"),
    ("asks women for favours in exchange for aid", "সাহায্যের বদলে মহিলাদের কাছে অনৈতিক সুবিধা চায়", "shahajjer bodole mohilader kache onoitik shubidha chay", "critical"),
    ("keeps our cards and does not return them", "আমাদের কার্ড রেখে দেয়, ফেরত দেয় না", "amader card rekhe dey, ferot dey na", "high"),
    ("lets his friends go first", "নিজের বন্ধুদের আগে দেয়", "nijer bondhuder age dey", "high"), ("laughed at my complaint", "আমার অভিযোগ শুনে হেসেছে", "amar obhijog shune hesheche", "high"),
]
ACTOR_FRAMES = [
    ("The {a} {b}.", "{a} {b}।", "{a} {b}."),
    ("A {a} at the distribution point {b}.", "বিতরণ কেন্দ্রের {a} {b}।", "Bitoron kendrer {a} {b}."),
    ("I want to report that the {a} {b}.", "জানাতে চাই যে {a} {b}।", "Janate chai je {a} {b}."),
]

# ---------------------------------------------------------------------------
# Safety and protection
# ---------------------------------------------------------------------------
PERPETRATORS = [
    ("Some men", "কিছু লোক", "Kichu lok"), ("A gang of boys", "একদল ছেলে", "Ekdol chele"), ("A neighbour", "এক প্রতিবেশী", "Ek protibeshi"),
    ("Thieves", "চোরেরা", "Chorera"), ("Strangers", "অচেনা লোক", "Ochena lok"), ("Armed men", "অস্ত্রধারী লোক", "Ostrodhari lok"), ("Drunk men", "মাতাল লোক", "Matal lok"),
]
VIOLENCE = [
    ("beat my son", "আমার ছেলেকে মেরেছে", "amar cheleke mereche"), ("threatened to kill us", "আমাদের মেরে ফেলার হুমকি দিয়েছে", "amader mere felar humki diyeche"),
    ("robbed our shelter at night", "রাতে আমাদের ঘরে ডাকাতি করেছে", "rate amader ghore dakati koreche"),
    ("harass girls on the way to the latrine", "ল্যাট্রিনে যাওয়ার পথে মেয়েদের হয়রানি করে", "latrine e jaoar pothe meyeder hoyrani kore"),
    ("follow women after dark", "অন্ধকারে মহিলাদের পিছু নেয়", "ondhokare mohilader pichu ney"),
    ("tried to take a child away", "একটি শিশুকে নিয়ে যাওয়ার চেষ্টা করেছে", "ekti shishuke niye jaoar cheshta koreche"),
    ("attacked us with knives", "ছুরি নিয়ে আমাদের উপর হামলা করেছে", "chhuri niye amader upor hamla koreche"),
    ("set fire to a shelter", "একটি ঘরে আগুন দিয়েছে", "ekti ghore agun diyeche"), ("stole our money and phone", "আমাদের টাকা ও ফোন চুরি করেছে", "amader taka o phone churi koreche"),
    ("are forcing a young girl to marry", "একটি অল্পবয়সী মেয়েকে জোর করে বিয়ে দিচ্ছে", "ekti olpoboyoshi meyeke jor kore biye dicche"),
    ("are extorting money from families", "পরিবারগুলো থেকে চাঁদা আদায় করছে", "poribargulo theke chada aday korche"),
    ("broke into our shelter", "আমাদের ঘরে ঢুকে পড়েছে", "amader ghore dhuke poreche"), ("grabbed a woman near the water point", "পানির কলের কাছে এক মহিলাকে জাপটে ধরেছে", "panir koler kache ek mohilake japte dhoreche"),
]
SAFETY_CLAUSES = [
    ("my child is missing", "আমার সন্তান হারিয়ে গেছে", "amar shontan hariye geche"), ("we are afraid to go out at night", "রাতে বের হতে ভয় পাই", "rate ber hote bhoy pai"),
    ("there was a fight and people were injured", "মারামারি হয়েছে, লোক আহত", "maramari hoyeche, lok ahoto"), ("a fire broke out in our row", "আমাদের সারিতে আগুন লেগেছে", "amader sharite agun legeche"),
    ("a woman was assaulted", "এক মহিলার উপর নির্যাতন হয়েছে", "ek mohilar upor nirjaton hoyeche"), ("it is not safe for girls here", "এখানে মেয়েরা নিরাপদ নয়", "ekhane meyera nirapod noy"),
    ("my husband beats me every day", "আমার স্বামী প্রতিদিন আমাকে মারধর করে", "amar shami protidin amake mardhor kore"),
    ("someone is threatening me on the phone", "কেউ ফোনে আমাকে হুমকি দিচ্ছে", "keu phone e amake humki dicche"),
    ("a girl was taken away by force", "একটি মেয়েকে জোর করে তুলে নিয়ে গেছে", "ekti meyeke jor kore tule niye geche"),
    ("there is no light and women get attacked", "আলো নেই, মহিলাদের উপর হামলা হয়", "alo nai, mohilader upor hamla hoy"),
    ("our things were stolen last night", "গত রাতে আমাদের জিনিস চুরি হয়েছে", "goto rate amader jinish churi hoyeche"),
]

# ---------------------------------------------------------------------------
# Suggestions and thanks
# ---------------------------------------------------------------------------
SUGGESTIONS = [
    ("a separate line for the elderly", "বয়স্কদের জন্য আলাদা লাইন", "boyoshkoder jonno alada line"), ("a waiting shed at the distribution point", "বিতরণ কেন্দ্রে বসার ছাউনি", "bitoron kendre boshar chhauni"),
    ("announcements one day before", "এক দিন আগে ঘোষণা", "ek din age ghoshona"), ("a notice board in every block", "প্রতি ব্লকে নোটিশ বোর্ড", "proti block e notice board"),
    ("distribution in the morning", "সকালে বিতরণ", "shokale bitoron"), ("a playground for children", "শিশুদের খেলার জায়গা", "shishuder khelar jayga"),
    ("home delivery for disabled people", "প্রতিবন্ধীদের বাড়িতে পৌঁছে দেওয়া", "protibondhider barite pouche deoa"), ("more water points", "আরও পানির কল", "aro panir kol"),
    ("training for women", "মহিলাদের জন্য প্রশিক্ষণ", "mohilader jonno proshikkhon"), ("a complaint box", "অভিযোগ বাক্স", "obhijog baksho"),
    ("a second counter", "আরেকটি কাউন্টার", "arekti counter"), ("benches for people who wait", "অপেক্ষার জন্য বেঞ্চ", "opekkhar jonno bench"),
]
SUGGEST_FRAMES = [
    ("I would like to suggest {a}.", "আমার পরামর্শ, {a} হলে ভালো হয়।", "Amar poramorsho, {a} hole bhalo hoy."),
    ("It would be better to have {a}.", "{a} থাকলে সবার সুবিধা হবে।", "{a} thakle shobar shubidha hobe."),
    ("Please consider {a}.", "অনুরোধ করছি {a} এর ব্যবস্থা করুন।", "Onurodh korchi {a} er bebostha korun."),
    ("Our request is {a}.", "আমাদের অনুরোধ {a}।", "Amader onurodh {a}."),
]
THANKS = [
    ("the new water point", "নতুন পানির কল", "notun panir kol"), ("the quick repair", "দ্রুত মেরামত", "druto meramot"), ("the help of the volunteers", "ভলান্টিয়ারদের সাহায্য", "volunteer der shahajjo"),
    ("the new road", "নতুন রাস্তা", "notun rasta"), ("the health camp", "স্বাস্থ্য ক্যাম্প", "shastho camp"), ("the good behaviour of the staff", "কর্মীদের ভালো ব্যবহার", "kormider bhalo bebohar"),
    ("the winter blankets", "শীতের কম্বল", "shiter kombol"), ("listening to our problems", "আমাদের কথা শোনা", "amader kotha shona"),
]
THANKS_FRAMES = [
    ("Thank you for {a}.", "{a} এর জন্য ধন্যবাদ।", "{a} er jonno dhonnobad."),
    ("We are grateful for {a}.", "{a} এর জন্য আমরা কৃতজ্ঞ।", "{a} er jonno amra kritoggo."),
    ("Many thanks to the team for {a}.", "{a} এর জন্য দলকে অনেক ধন্যবাদ।", "{a} er jonno dol ke onek dhonnobad."),
]

# Messages that are not complaints at all.
NEUTRAL = [
    ("hello", "হ্যালো", "hello bhai"), ("good evening", "শুভ সন্ধ্যা", "shuvo shondha"), ("test message", "পরীক্ষা", "porikkha"),
    ("how are you", "কেমন আছেন", "kemon achen"), ("I will call later", "পরে ফোন করব", "pore phone korbo"), ("wrong number", "ভুল নম্বর", "bhul number"),
    ("who are you", "আপনি কে", "apni ke"), ("ok fine", "ঠিক আছে", "thik ache"), ("what is the time", "কয়টা বাজে", "koyta baje"),
    ("see you tomorrow", "কাল দেখা হবে ইনশাআল্লাহ", "kal dekha hobe"), ("please call me", "আমাকে ফোন দিন", "amake phone din"), ("yes", "হ্যাঁ", "ha"),
    ("no problem", "সমস্যা নেই", "shomossha nai"), ("where is the office", "অফিস কোথায়", "office kothay"), ("my name is Karim", "আমার নাম করিম", "amar nam Karim"),
]

GREET = [("Sir, ", "স্যার, ", "Sir, "), ("Hello, ", "আসসালামু আলাইকুম, ", "Assalamu alaikum, "), ("Please help. ", "দয়া করে দেখুন। ", "Doya kore dekhun. "),
         ("Complaint: ", "অভিযোগ: ", "Obhijog: "), ("Dear team, ", "ভাই, ", "Bhai, ")]
CLOSE = [(" Block B-03.", " ব্লক B-02।", " B-05 theke bolchi."), (" Please take action.", " দয়া করে ব্যবস্থা নিন।", " Doya kore bebostha nin."),
         (" We live in Hillside North.", " আমরা রিভারসাইডে থাকি।", " Amra Upper Ridge e thaki."), (" Nobody listens to us.", " কেউ আমাদের কথা শোনে না।", " Keu amader kotha shone na.")]

# Spellings people really use when typing Bangla in Latin letters.
ROMAN_VARIANTS = [(r"che\b", "se"), (r"chh", "ch"), (r"\bnai\b", "nei"), (r"sh", "s"), (r"\bkore\b", "kore"), (r"oi\b", "oy"), (r"\bamader\b", "amader"), (r"cche\b", "cchey"), (r"\bkhub\b", "khob")]


def _cap(s: str) -> str:
    return s[:1].upper() + s[1:] if s else s


LANGUAGES = ("en", "bn", "bn-latn")        # the order of every vocabulary tuple below


def generated(seed: int = 0, per_category: int = 260, with_language: bool = False) -> list[tuple]:
    """
    (text, category, urgency or '') – urgency '' means: derive it from the category and urgency words.
    With `with_language` a fourth value says which language the sentence was built in.
    """
    rng = random.Random(seed)
    rows: list[tuple[str, str, str, str]] = []
    l = 0

    def emit(category: str, text: str, urgency: str = "") -> None:
        rows.append((re.sub(r"\s+", " ", text).strip(), category, urgency, LANGUAGES[l]))

    for _ in range(per_category):
        l = rng.randrange(3)
        a, b, f = rng.choice(ITEMS), rng.choice(ITEM_PROBLEMS), rng.choice(ITEM_FRAMES)
        emit("assistance", f[l].format(a=a[l], b=b[l]))

        l = rng.randrange(3)
        c, s = rng.choice(EXCLUSION_CONTEXT), rng.choice(EXCLUSION)
        emit("exclusion", _cap((c[l] + " " + s[l]).strip()) + ("।" if l == 1 else "."))

        l = rng.randrange(3)
        a, b, f = rng.choice(SHELTER_PARTS), rng.choice(SHELTER_DAMAGE), rng.choice(SHELTER_FRAMES)
        emit("shelter", _cap(f[l].format(a=a[l], b=b[l])))

        l = rng.randrange(3)
        if rng.random() < 0.6:
            a, b, f = rng.choice(FACILITIES), rng.choice(FACILITY_PROBLEMS), rng.choice(FACILITY_FRAMES)
            emit("services", f[l].format(a=a[l], b=b[l]))
        else:
            emit("services", _cap(rng.choice(SERVICE_CLAUSES)[l]) + ("।" if l == 1 else "."))

        l = rng.randrange(3)
        a, b, f = rng.choice(ACTORS), rng.choice(MISCONDUCT), rng.choice(ACTOR_FRAMES)
        emit("staff_conduct", _cap(f[l].format(a=a[l], b=b[l])), b[3])

        l = rng.randrange(3)
        if rng.random() < 0.6:
            emit("safety", rng.choice(PERPETRATORS)[l] + " " + rng.choice(VIOLENCE)[l] + ("।" if l == 1 else "."), "critical")
        else:
            emit("safety", _cap(rng.choice(SAFETY_CLAUSES)[l]) + ("।" if l == 1 else "."), "critical")

        l = rng.randrange(3)
        if rng.random() < 0.6:
            emit("feedback", _cap(rng.choice(SUGGEST_FRAMES)[l].format(a=rng.choice(SUGGESTIONS)[l])), "low")
        else:
            emit("feedback", _cap(rng.choice(THANKS_FRAMES)[l].format(a=rng.choice(THANKS)[l])), "low")

    for _ in range(per_category // 3):
        l = rng.randrange(3)
        emit("other", rng.choice(NEUTRAL)[l] + rng.choice(["", "", "?", ".", "!!"]), "normal")
    return rows if with_language else [row[:3] for row in rows]


def language_index(text: str) -> int:
    """0 English, 1 Bangla script, 2 romanised Bangla – a rough guess, only used to pick matching add-ons."""
    if re.search(r"[\u0980-\u09FF]", text):
        return 1
    words = set(re.findall(r"[a-z']+", text.lower()))
    return 2 if words & {"amar", "amader", "nai", "kore", "hoy", "theke", "ar", "ki", "er", "ami", "amra", "keu", "khub", "na", "ache", "geche", "diyeche", "hoyeche"} else 0


def augment(text: str, rng: random.Random, copies: int = 2) -> list[str]:
    """Variations of one written complaint: greeting, closing line, case, punctuation, spelling."""
    l = language_index(text)
    out: list[str] = []
    for _ in range(copies):
        t = text
        if rng.random() < 0.5:
            t = rng.choice(GREET)[l] + t
        if rng.random() < 0.5:
            t = t + rng.choice(CLOSE)[l]
        r = rng.random()
        if r < 0.3:
            t = t.lower()
        elif r < 0.5:
            t = re.sub(r"[,.।!]", "", t)
        if l == 2 and rng.random() < 0.6:
            for pattern, replacement in rng.sample(ROMAN_VARIANTS, 3):
                t = re.sub(pattern, replacement, t)
        if l != 1 and rng.random() < 0.3:
            words = t.split()
            i = rng.randrange(len(words))
            if len(words[i]) > 5:
                j = rng.randrange(1, len(words[i]) - 1)
                words[i] = words[i][:j] + words[i][j + 1:]
            t = " ".join(words)
        if t != text and t not in out:
            out.append(t)
    return out
