// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data489.g.dart';

@JsonSerializable()
class Data489 {
  const Data489({required this.requestId});

  factory Data489.fromJson(Map<String, Object?> json) =>
      _$Data489FromJson(json);

  @JsonKey(name: 'request_id')
  final String requestId;

  Map<String, Object?> toJson() => _$Data489ToJson(this);
}
