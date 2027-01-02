// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'deliveries3.dart';

part 'data79.g.dart';

@JsonSerializable()
class Data79 {
  const Data79({
    required this.deliveries,
    required this.rev,
    required this.nextCursor,
  });

  factory Data79.fromJson(Map<String, Object?> json) => _$Data79FromJson(json);

  final List<Deliveries3> deliveries;
  final String? rev;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data79ToJson(this);
}
