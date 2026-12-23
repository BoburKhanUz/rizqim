// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data305.g.dart';

@JsonSerializable()
class Data305 {
  const Data305({
    required this.requestId,
    required this.printerId,
    required this.targetDevice,
  });

  factory Data305.fromJson(Map<String, Object?> json) =>
      _$Data305FromJson(json);

  @JsonKey(name: 'request_id')
  final String requestId;
  @JsonKey(name: 'printer_id')
  final int? printerId;
  @JsonKey(name: 'target_device')
  final String? targetDevice;

  Map<String, Object?> toJson() => _$Data305ToJson(this);
}
