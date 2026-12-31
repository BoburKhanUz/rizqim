// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data358.g.dart';

@JsonSerializable()
class Data358 {
  const Data358({
    required this.receiptUuid,
    required this.lines,
    required this.created,
    required this.total,
    required this.already,
  });

  factory Data358.fromJson(Map<String, Object?> json) =>
      _$Data358FromJson(json);

  @JsonKey(name: 'receipt_uuid')
  final String receiptUuid;
  final int lines;
  final int created;
  final String total;
  final bool already;

  Map<String, Object?> toJson() => _$Data358ToJson(this);
}
