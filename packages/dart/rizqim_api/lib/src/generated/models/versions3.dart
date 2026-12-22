// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'versions3.g.dart';

@JsonSerializable()
class Versions3 {
  const Versions3({
    required this.versionNo,
    required this.validFrom,
    required this.validTo,
    required this.source,
    required this.note,
    required this.author,
    required this.unitCostThen,
    required this.statusThen,
  });

  factory Versions3.fromJson(Map<String, Object?> json) =>
      _$Versions3FromJson(json);

  @JsonKey(name: 'version_no')
  final int versionNo;
  @JsonKey(name: 'valid_from')
  final String? validFrom;
  @JsonKey(name: 'valid_to')
  final String? validTo;
  final String source;
  final String? note;
  final String? author;
  @JsonKey(name: 'unit_cost_then')
  final String? unitCostThen;
  @JsonKey(name: 'status_then')
  final String statusThen;

  Map<String, Object?> toJson() => _$Versions3ToJson(this);
}
