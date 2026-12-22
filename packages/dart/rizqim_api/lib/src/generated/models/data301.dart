// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bookings.dart';

part 'data301.g.dart';

@JsonSerializable()
class Data301 {
  const Data301({required this.bookings});

  factory Data301.fromJson(Map<String, Object?> json) =>
      _$Data301FromJson(json);

  final List<Bookings> bookings;

  Map<String, Object?> toJson() => _$Data301ToJson(this);
}
