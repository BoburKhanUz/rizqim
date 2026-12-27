// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'invoice.dart';

part 'notice2.g.dart';

@JsonSerializable()
class Notice2 {
  const Notice2({
    required this.level,
    required this.message,
    required this.daysOverdue,
    required this.lockAt,
    required this.invoice,
  });

  factory Notice2.fromJson(Map<String, Object?> json) =>
      _$Notice2FromJson(json);

  final String level;
  final String message;
  @JsonKey(name: 'days_overdue')
  final int daysOverdue;
  @JsonKey(name: 'lock_at')
  final String? lockAt;
  final Invoice? invoice;

  Map<String, Object?> toJson() => _$Notice2ToJson(this);
}
