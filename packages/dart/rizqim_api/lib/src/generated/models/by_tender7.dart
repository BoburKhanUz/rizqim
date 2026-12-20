// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'by_tender7.g.dart';

@JsonSerializable()
class ByTender7 {
  const ByTender7({
    required this.tender,
    required this.count,
    required this.amount,
  });

  factory ByTender7.fromJson(Map<String, Object?> json) =>
      _$ByTender7FromJson(json);

  final String tender;
  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$ByTender7ToJson(this);
}
