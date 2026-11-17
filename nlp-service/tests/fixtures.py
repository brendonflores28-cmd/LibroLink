"""A small thesis-like PDF with known text, plus the question sets used to tune and test Ask-the-PDF."""
from __future__ import annotations

TITLE = "Flood Early Warning System for Coastal Barangays Using River Water Level Sensors"
AUTHORS = ["Maria Clara Santos", "Juan Dela Cruz"]
INSTITUTION = "Mindoro State University"
DEGREE = "Bachelor of Science in Information Technology"
YEAR = "2023"

PAGES = [
    # page 1: title page (drawn with real font sizes by build_pdf)
    None,
    (
        "Chapter 1 Introduction. Flooding is a recurring problem in the coastal barangays of Bongabong, Oriental Mindoro. "
        "Every rainy season the rivers rise quickly and residents receive no warning, which puts families and farm animals at risk. "
        "The study developed a flood early warning system that sends SMS alerts to residents when the river water level passes a safe threshold. "
        "The purpose of the study was to reduce the damage caused by floods and to give barangay officials more time to evacuate families."
    ),
    (
        "Chapter 2 Methodology. The study used a descriptive-developmental research design. The system was built with the Agile prototyping model "
        "in four iterations. A total of 120 respondents took part in the evaluation. They were selected through stratified random sampling "
        "from three coastal barangays. The instrument was a researcher-made questionnaire with a five-point Likert scale. "
        "The questionnaire was validated by three experts in information technology. The system was evaluated using the ISO 25010 software quality standard."
    ),
    (
        "Chapter 3 Results. The respondents rated the usability of the system with an overall mean of 4.52, interpreted as Excellent. "
        "The ultrasonic water level sensors detected a rising river within 30 seconds. The SMS delivery rate was 97 percent during the field test. "
        "Reliability received a mean of 4.40 and functional suitability received a mean of 4.61."
    ),
    (
        "Chapter 4 Conclusion and Recommendations. The study concludes that the flood early warning system is functional, reliable and acceptable to residents. "
        "Future researchers are advised to add a rain gauge to improve the prediction of heavy rainfall and to test the system in more barangays. "
        "The barangay officials should be trained to maintain the sensors every month."
    ),
]

# Questions that the PDF answers: the key words are what a correct answer must contain.
IN_PDF = [
    ("What sampling method was used?", ["stratified"]),
    ("How many respondents took part?", ["120"]),
    ("What was the SMS delivery rate?", ["97"]),
    ("Which standard was used to evaluate the system?", ["ISO 25010"]),
    ("What problem does the study address?", ["flood"]),
    ("What did the researchers recommend for future studies?", ["rain gauge"]),
    ("Who validated the questionnaire?", ["three experts"]),
    ("What was the mean usability rating?", ["4.52"]),
    ("Where was the study conducted?", ["Bongabong"]),
    ("What research design was used?", ["descriptive-developmental"]),
]

# Nothing to do with the PDF: must always get the fixed message.
UNRELATED = [
    "What is the capital of France?",
    "what is 2+2",
    "write a poem",
    "who is the president",
    "hello",
    "how are you today?",
    "tell me a joke",
    "what is the weather like in Manila today?",
    "who won the 2018 world cup?",
    "explain quantum physics to me",
]

# Partly related: about the same topic but not answered by the PDF (refuse), or answered (answer).
EDGE = [
    ("How does the system compare with Google Flood Hub?", False),
    ("What is the population of Bongabong?", False),
    ("How much did the sensors cost?", False),
    ("Who wrote this study?", True),
    ("Summarize this document", True),
]


def build_pdf() -> bytes:
    """Page 1 has the title (large), the authors, institution, degree, adviser and date; pages 2 to 5 hold the body text."""
    import pymupdf

    doc = pymupdf.open()
    page = doc.new_page(width=595, height=842)
    page.insert_textbox(pymupdf.Rect(60, 120, 535, 230), TITLE, fontsize=20, fontname="helv", align=1)
    y = 270
    for name in AUTHORS:
        page.insert_text((200, y), name, fontsize=12, fontname="helv")
        y += 18
    for line in (INSTITUTION, "Bongabong Campus", "In partial fulfillment of the requirements for the degree", DEGREE, "Adviser: Prof. Jose P. Rizal", "March 2023"):
        page.insert_text((150, y + 30), line, fontsize=11, fontname="helv")
        y += 20
    for body in PAGES[1:]:
        p = doc.new_page(width=595, height=842)
        p.insert_textbox(pymupdf.Rect(60, 60, 535, 700), body, fontsize=11, fontname="helv")
    data = doc.tobytes()
    doc.close()
    return data
