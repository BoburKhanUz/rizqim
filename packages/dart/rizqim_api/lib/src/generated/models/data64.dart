// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'deliveries2.dart';

part 'data64.g.dart';

@JsonSerializable()
class Data64 {
  const Data64({required this.deliveries, required this.nextCursor});

  factory Data64.fromJson(Map<String, Object?> json) => _$Data64FromJson(json);

  final List<Deliveries2> deliveries;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data64ToJson(this);
}
