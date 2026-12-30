// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'fail_reason.dart';

part 'fail5.g.dart';

@JsonSerializable()
class Fail5 {
  const Fail5({
    required this.reason,
    required this.note,
    required this.failedAt,
    required this.canReturnAt,
  });

  factory Fail5.fromJson(Map<String, Object?> json) => _$Fail5FromJson(json);

  final FailReason reason;
  final String? note;
  @JsonKey(name: 'failed_at')
  final String failedAt;
  @JsonKey(name: 'can_return_at')
  final String canReturnAt;

  Map<String, Object?> toJson() => _$Fail5ToJson(this);
}
