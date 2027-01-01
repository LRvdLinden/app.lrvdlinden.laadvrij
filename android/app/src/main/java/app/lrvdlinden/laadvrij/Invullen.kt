package app.lrvdlinden.laadvrij

private val PLEK = Regex("%([1-9])")
/** Laadvrij is alleen Nederlands; Routevrij vertaalt dezelfde zinnen in vier talen. Zo blijven de gedeelde bestanden gelijk. */
fun tr(nl: String, vararg x: Any?): String = if (x.isEmpty()) nl else PLEK.replace(nl) { m -> x.getOrNull(m.groupValues[1].toInt() - 1)?.toString() ?: "" }
