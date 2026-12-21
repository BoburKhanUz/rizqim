// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account.dart';
import 'member.dart';
import 'usage.dart';

part 'data303.g.dart';

@JsonSerializable()
class Data303 {
  const Data303({
    required this.account,
    required this.member,
    required this.usage,
  });

  factory Data303.fromJson(Map<String, Object?> json) =>
      _$Data303FromJson(json);

  final Account account;
  final Member member;
  final Usage usage;

  Map<String, Object?> toJson() => _$Data303ToJson(this);
}
