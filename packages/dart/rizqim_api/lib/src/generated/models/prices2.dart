// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'prices2.g.dart';

@JsonSerializable()
class Prices2 {
  const Prices2({
    required this.id,
    required this.price,
    required this.effectiveFrom,
    required this.source,
    required this.note,
    required this.author,
  });

  factory Prices2.fromJson(Map<String, Object?> json) =>
      _$Prices2FromJson(json);

  final int id;
  final String price;
  @JsonKey(name: 'effective_from')
  final String effectiveFrom;
  final String source;
  final String? note;
  final String? author;

  Map<String, Object?> toJson() => _$Prices2ToJson(this);
}
