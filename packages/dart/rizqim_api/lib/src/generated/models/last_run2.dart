// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'last_run2.g.dart';

@JsonSerializable()
class LastRun2 {
  const LastRun2({
    required this.businessDate,
    required this.status,
    required this.dueAt,
    required this.sentAt,
    required this.error,
  });

  factory LastRun2.fromJson(Map<String, Object?> json) =>
      _$LastRun2FromJson(json);

  @JsonKey(name: 'business_date')
  final String businessDate;
  final String status;
  @JsonKey(name: 'due_at')
  final String? dueAt;
  @JsonKey(name: 'sent_at')
  final String? sentAt;
  final String? error;

  Map<String, Object?> toJson() => _$LastRun2ToJson(this);
}
