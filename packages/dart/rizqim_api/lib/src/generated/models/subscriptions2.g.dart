// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'subscriptions2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Subscriptions2 _$Subscriptions2FromJson(Map<String, dynamic> json) =>
    Subscriptions2(
      branchId: (json['branch_id'] as num?)?.toInt(),
      mode: json['mode'] == null
          ? null
          : OrderAlertMode.fromJson(json['mode'] as String),
    );

Map<String, dynamic> _$Subscriptions2ToJson(Subscriptions2 instance) =>
    <String, dynamic>{'branch_id': instance.branchId, 'mode': instance.mode};
