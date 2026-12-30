// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device27.dart';
import 'errors2.dart';

part 'data507.g.dart';

@JsonSerializable()
class Data507 {
  const Data507({
    required this.serverTime,
    required this.device,
    required this.errors,
    required this.errorsCount,
  });

  factory Data507.fromJson(Map<String, Object?> json) =>
      _$Data507FromJson(json);

  @JsonKey(name: 'server_time')
  final String serverTime;
  final Device27 device;
  final List<Errors2> errors;
  @JsonKey(name: 'errors_count')
  final int errorsCount;

  Map<String, Object?> toJson() => _$Data507ToJson(this);
}
