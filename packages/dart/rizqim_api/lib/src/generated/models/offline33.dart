// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'offline33.g.dart';

@JsonSerializable()
class Offline33 {
  const Offline33({required this.count, required this.amount});

  factory Offline33.fromJson(Map<String, Object?> json) =>
      _$Offline33FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Offline33ToJson(this);
}
