// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'deliveries.dart';

part 'data17.g.dart';

@JsonSerializable()
class Data17 {
  const Data17({
    required this.deliveries,
    required this.rev,
    required this.nextCursor,
  });

  factory Data17.fromJson(Map<String, Object?> json) => _$Data17FromJson(json);

  final List<Deliveries> deliveries;
  final String? rev;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data17ToJson(this);
}
