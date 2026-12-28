// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'fail_reason.dart';

part 'fail.g.dart';

@JsonSerializable()
class Fail {
  const Fail({
    required this.reason,
    required this.note,
    required this.failedAt,
    required this.canReturnAt,
  });

  factory Fail.fromJson(Map<String, Object?> json) => _$FailFromJson(json);

  final FailReason reason;
  final String? note;
  @JsonKey(name: 'failed_at')
  final String failedAt;
  @JsonKey(name: 'can_return_at')
  final String canReturnAt;

  Map<String, Object?> toJson() => _$FailToJson(this);
}
