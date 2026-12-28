// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'subscriptions.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Subscriptions _$SubscriptionsFromJson(Map<String, dynamic> json) =>
    Subscriptions(
      branchId: (json['branch_id'] as num?)?.toInt(),
      mode: json['mode'] == null
          ? null
          : OrderAlertMode.fromJson(json['mode'] as String),
    );

Map<String, dynamic> _$SubscriptionsToJson(Subscriptions instance) =>
    <String, dynamic>{'branch_id': instance.branchId, 'mode': instance.mode};
