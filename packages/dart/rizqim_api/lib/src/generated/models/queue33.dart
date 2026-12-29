// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'queue33.g.dart';

@JsonSerializable()
class Queue33 {
  const Queue33({this.size, this.oldestAt});

  factory Queue33.fromJson(Map<String, Object?> json) =>
      _$Queue33FromJson(json);

  final int? size;
  @JsonKey(name: 'oldest_at')
  final DateTime? oldestAt;

  Map<String, Object?> toJson() => _$Queue33ToJson(this);
}
