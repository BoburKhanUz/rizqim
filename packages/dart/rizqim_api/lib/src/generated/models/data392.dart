// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bookings.dart';

part 'data392.g.dart';

@JsonSerializable()
class Data392 {
  const Data392({required this.bookings});

  factory Data392.fromJson(Map<String, Object?> json) =>
      _$Data392FromJson(json);

  final List<Bookings> bookings;

  Map<String, Object?> toJson() => _$Data392ToJson(this);
}
