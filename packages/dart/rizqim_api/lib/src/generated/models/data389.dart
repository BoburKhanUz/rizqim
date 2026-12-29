// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bookings.dart';

part 'data389.g.dart';

@JsonSerializable()
class Data389 {
  const Data389({required this.bookings});

  factory Data389.fromJson(Map<String, Object?> json) =>
      _$Data389FromJson(json);

  final List<Bookings> bookings;

  Map<String, Object?> toJson() => _$Data389ToJson(this);
}
