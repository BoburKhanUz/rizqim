// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device24.dart';
import 'errors2.dart';

part 'data421.g.dart';

@JsonSerializable()
class Data421 {
  const Data421({
    required this.serverTime,
    required this.device,
    required this.errors,
    required this.errorsCount,
  });

  factory Data421.fromJson(Map<String, Object?> json) =>
      _$Data421FromJson(json);

  @JsonKey(name: 'server_time')
  final String serverTime;
  final Device24 device;
  final List<Errors2> errors;
  @JsonKey(name: 'errors_count')
  final int errorsCount;

  Map<String, Object?> toJson() => _$Data421ToJson(this);
}
