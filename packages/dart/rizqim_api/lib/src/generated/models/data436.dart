// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data436.g.dart';

@JsonSerializable()
class Data436 {
  const Data436({
    required this.requestId,
    required this.printerId,
    required this.targetDevice,
  });

  factory Data436.fromJson(Map<String, Object?> json) =>
      _$Data436FromJson(json);

  @JsonKey(name: 'request_id')
  final String requestId;
  @JsonKey(name: 'printer_id')
  final int? printerId;
  @JsonKey(name: 'target_device')
  final String? targetDevice;

  Map<String, Object?> toJson() => _$Data436ToJson(this);
}
