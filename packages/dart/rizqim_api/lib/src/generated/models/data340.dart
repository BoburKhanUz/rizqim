// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipt2.dart';

part 'data340.g.dart';

@JsonSerializable()
class Data340 {
  const Data340({required this.replayed, required this.receipt});

  factory Data340.fromJson(Map<String, Object?> json) =>
      _$Data340FromJson(json);

  final bool replayed;
  final Receipt2 receipt;

  Map<String, Object?> toJson() => _$Data340ToJson(this);
}
