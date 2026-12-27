// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bookings.dart';

part 'data340.g.dart';

@JsonSerializable()
class Data340 {
  const Data340({required this.bookings});

  factory Data340.fromJson(Map<String, Object?> json) =>
      _$Data340FromJson(json);

  final List<Bookings> bookings;

  Map<String, Object?> toJson() => _$Data340ToJson(this);
}
