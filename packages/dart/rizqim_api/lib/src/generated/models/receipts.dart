// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines27.dart';

part 'receipts.g.dart';

@JsonSerializable()
class Receipts {
  const Receipts({
    required this.uuid,
    required this.occurredAt,
    required this.lines,
  });

  factory Receipts.fromJson(Map<String, Object?> json) =>
      _$ReceiptsFromJson(json);

  final String uuid;
  @JsonKey(name: 'occurred_at')
  final String occurredAt;
  final List<Lines27> lines;

  Map<String, Object?> toJson() => _$ReceiptsToJson(this);
}
