// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'manual_mark3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ManualMark3 _$ManualMark3FromJson(Map<String, dynamic> json) => ManualMark3(
  terminal: json['terminal'] as String,
  number: json['number'] as String,
  issuedAt: json['issued_at'] as String,
  sign: json['sign'] as String?,
  reason: json['reason'] as String,
  hasPhoto: json['has_photo'] as bool,
  mayBeRegistered: json['may_be_registered'] as bool,
  markedBy: json['marked_by'] == null
      ? null
      : MarkedBy3.fromJson(json['marked_by'] as Map<String, dynamic>),
  approvedBy: json['approved_by'] == null
      ? null
      : ApprovedBy3.fromJson(json['approved_by'] as Map<String, dynamic>),
  byRizqim: json['by_rizqim'] as bool,
  createdAt: json['created_at'] as String,
);

Map<String, dynamic> _$ManualMark3ToJson(ManualMark3 instance) =>
    <String, dynamic>{
      'terminal': instance.terminal,
      'number': instance.number,
      'issued_at': instance.issuedAt,
      'sign': instance.sign,
      'reason': instance.reason,
      'has_photo': instance.hasPhoto,
      'may_be_registered': instance.mayBeRegistered,
      'marked_by': instance.markedBy,
      'approved_by': instance.approvedBy,
      'by_rizqim': instance.byRizqim,
      'created_at': instance.createdAt,
    };
