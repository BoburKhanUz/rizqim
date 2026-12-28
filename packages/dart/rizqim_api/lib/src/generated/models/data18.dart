// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'deliveries.dart';

part 'data18.g.dart';

@JsonSerializable()
class Data18 {
  const Data18({
    required this.deliveries,
    required this.rev,
    required this.nextCursor,
  });

  factory Data18.fromJson(Map<String, Object?> json) => _$Data18FromJson(json);

  final List<Deliveries> deliveries;
  final String? rev;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data18ToJson(this);
}
