// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bookings.dart';

part 'data329.g.dart';

@JsonSerializable()
class Data329 {
  const Data329({required this.bookings});

  factory Data329.fromJson(Map<String, Object?> json) =>
      _$Data329FromJson(json);

  final List<Bookings> bookings;

  Map<String, Object?> toJson() => _$Data329ToJson(this);
}
