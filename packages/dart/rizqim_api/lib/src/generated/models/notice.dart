// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'notice.g.dart';

@JsonSerializable()
class Notice {
  const Notice({
    required this.id,
    required this.deviceName,
    required this.platform,
    required this.signedInAt,
  });

  factory Notice.fromJson(Map<String, Object?> json) => _$NoticeFromJson(json);

  final String id;
  @JsonKey(name: 'device_name')
  final String? deviceName;
  final String? platform;
  @JsonKey(name: 'signed_in_at')
  final String signedInAt;

  Map<String, Object?> toJson() => _$NoticeToJson(this);
}
