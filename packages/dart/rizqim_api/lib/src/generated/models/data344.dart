// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count.dart';

part 'data344.g.dart';

@JsonSerializable()
class Data344 {
  const Data344({required this.replayed, required this.count});

  factory Data344.fromJson(Map<String, Object?> json) =>
      _$Data344FromJson(json);

  final bool replayed;
  final Count count;

  Map<String, Object?> toJson() => _$Data344ToJson(this);
}
