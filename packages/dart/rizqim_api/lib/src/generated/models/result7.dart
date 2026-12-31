// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'result7.g.dart';

@JsonSerializable()
class Result7 {
  const Result7({
    required this.receiptUuid,
    required this.lines,
    required this.created,
    required this.total,
  });

  factory Result7.fromJson(Map<String, Object?> json) =>
      _$Result7FromJson(json);

  @JsonKey(name: 'receipt_uuid')
  final String receiptUuid;
  final int lines;
  final int created;
  final String total;

  Map<String, Object?> toJson() => _$Result7ToJson(this);
}
