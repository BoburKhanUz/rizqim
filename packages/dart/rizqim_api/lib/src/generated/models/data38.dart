// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'delivery_state.dart';

part 'data38.g.dart';

@JsonSerializable()
class Data38 {
  const Data38({
    required this.uuid,
    required this.state,
    required this.version,
  });

  factory Data38.fromJson(Map<String, Object?> json) => _$Data38FromJson(json);

  final String uuid;
  final DeliveryState state;
  final int version;

  Map<String, Object?> toJson() => _$Data38ToJson(this);
}
