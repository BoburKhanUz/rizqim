// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'fail_reason.dart';

part 'fail2.g.dart';

@JsonSerializable()
class Fail2 {
  const Fail2({
    required this.reason,
    required this.note,
    required this.failedAt,
    required this.canReturnAt,
  });

  factory Fail2.fromJson(Map<String, Object?> json) => _$Fail2FromJson(json);

  final FailReason reason;
  final String? note;
  @JsonKey(name: 'failed_at')
  final String failedAt;
  @JsonKey(name: 'can_return_at')
  final String canReturnAt;

  Map<String, Object?> toJson() => _$Fail2ToJson(this);
}
