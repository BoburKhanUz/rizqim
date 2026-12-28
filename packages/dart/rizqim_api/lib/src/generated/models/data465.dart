// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device26.dart';
import 'errors2.dart';

part 'data465.g.dart';

@JsonSerializable()
class Data465 {
  const Data465({
    required this.serverTime,
    required this.device,
    required this.errors,
    required this.errorsCount,
  });

  factory Data465.fromJson(Map<String, Object?> json) =>
      _$Data465FromJson(json);

  @JsonKey(name: 'server_time')
  final String serverTime;
  final Device26 device;
  final List<Errors2> errors;
  @JsonKey(name: 'errors_count')
  final int errorsCount;

  Map<String, Object?> toJson() => _$Data465ToJson(this);
}
