// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'delivery_state.dart';

part 'data47.g.dart';

@JsonSerializable()
class Data47 {
  const Data47({
    required this.uuid,
    required this.state,
    required this.version,
  });

  factory Data47.fromJson(Map<String, Object?> json) => _$Data47FromJson(json);

  final String uuid;
  final DeliveryState state;
  final int version;

  Map<String, Object?> toJson() => _$Data47ToJson(this);
}
