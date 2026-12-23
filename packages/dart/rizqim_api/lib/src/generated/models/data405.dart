// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device24.dart';
import 'errors2.dart';

part 'data405.g.dart';

@JsonSerializable()
class Data405 {
  const Data405({
    required this.serverTime,
    required this.device,
    required this.errors,
    required this.errorsCount,
  });

  factory Data405.fromJson(Map<String, Object?> json) =>
      _$Data405FromJson(json);

  @JsonKey(name: 'server_time')
  final String serverTime;
  final Device24 device;
  final List<Errors2> errors;
  @JsonKey(name: 'errors_count')
  final int errorsCount;

  Map<String, Object?> toJson() => _$Data405ToJson(this);
}
