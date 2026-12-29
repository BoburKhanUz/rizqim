// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries2.dart';

part 'data36.g.dart';

@JsonSerializable()
class Data36 {
  const Data36({required this.entries, required this.nextCursor});

  factory Data36.fromJson(Map<String, Object?> json) => _$Data36FromJson(json);

  final List<Entries2> entries;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data36ToJson(this);
}
