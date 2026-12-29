// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device26.dart';
import 'errors2.dart';

part 'data488.g.dart';

@JsonSerializable()
class Data488 {
  const Data488({
    required this.serverTime,
    required this.device,
    required this.errors,
    required this.errorsCount,
  });

  factory Data488.fromJson(Map<String, Object?> json) =>
      _$Data488FromJson(json);

  @JsonKey(name: 'server_time')
  final String serverTime;
  final Device26 device;
  final List<Errors2> errors;
  @JsonKey(name: 'errors_count')
  final int errorsCount;

  Map<String, Object?> toJson() => _$Data488ToJson(this);
}
