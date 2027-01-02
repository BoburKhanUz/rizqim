// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data376.g.dart';

@JsonSerializable()
class Data376 {
  const Data376({
    required this.receiptUuid,
    required this.lines,
    required this.created,
    required this.total,
    required this.already,
  });

  factory Data376.fromJson(Map<String, Object?> json) =>
      _$Data376FromJson(json);

  @JsonKey(name: 'receipt_uuid')
  final String receiptUuid;
  final int lines;
  final int created;
  final String total;
  final bool already;

  Map<String, Object?> toJson() => _$Data376ToJson(this);
}
