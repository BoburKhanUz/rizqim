// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bookings.dart';

part 'data384.g.dart';

@JsonSerializable()
class Data384 {
  const Data384({required this.bookings});

  factory Data384.fromJson(Map<String, Object?> json) =>
      _$Data384FromJson(json);

  final List<Bookings> bookings;

  Map<String, Object?> toJson() => _$Data384ToJson(this);
}
