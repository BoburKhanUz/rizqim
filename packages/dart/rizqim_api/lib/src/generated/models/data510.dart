// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device27.dart';
import 'errors2.dart';

part 'data510.g.dart';

@JsonSerializable()
class Data510 {
  const Data510({
    required this.serverTime,
    required this.device,
    required this.errors,
    required this.errorsCount,
  });

  factory Data510.fromJson(Map<String, Object?> json) =>
      _$Data510FromJson(json);

  @JsonKey(name: 'server_time')
  final String serverTime;
  final Device27 device;
  final List<Errors2> errors;
  @JsonKey(name: 'errors_count')
  final int errorsCount;

  Map<String, Object?> toJson() => _$Data510ToJson(this);
}
