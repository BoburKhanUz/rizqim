// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bookings.dart';

part 'data420.g.dart';

@JsonSerializable()
class Data420 {
  const Data420({required this.bookings});

  factory Data420.fromJson(Map<String, Object?> json) =>
      _$Data420FromJson(json);

  final List<Bookings> bookings;

  Map<String, Object?> toJson() => _$Data420ToJson(this);
}
