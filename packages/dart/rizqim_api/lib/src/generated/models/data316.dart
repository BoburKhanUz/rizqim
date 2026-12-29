// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data316.g.dart';

@JsonSerializable()
class Data316 {
  const Data316({
    required this.userId,
    required this.staffCode,
    required this.pinSetAt,
  });

  factory Data316.fromJson(Map<String, Object?> json) =>
      _$Data316FromJson(json);

  @JsonKey(name: 'user_id')
  final int userId;
  @JsonKey(name: 'staff_code')
  final String? staffCode;
  @JsonKey(name: 'pin_set_at')
  final String? pinSetAt;

  Map<String, Object?> toJson() => _$Data316ToJson(this);
}
